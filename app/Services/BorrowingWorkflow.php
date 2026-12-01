<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\EquipmentUnit;
use App\Models\InboxNotification;
use App\Models\User;
use App\Support\SchoolSchedule;
use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BorrowingWorkflow
{
    public function submit(User $borrower, array $ids, array $data): Borrowing
    {
        $slot = SchoolSchedule::fromInput($data);
        $this->require($ids !== [] && count($ids) === count(array_unique($ids)), 'unit', 'Pilih minimal satu unit tanpa duplikasi.');
        if (isset($slot['school_date'])) {
            $this->require($slot['school_date'] >= today(SchoolTime::ZONE)->toDateString()
                && ($slot['due_at'] === null || $slot['due_at']->gt(now())), 'school_date', 'Pilih tanggal dan sesi yang masih berlaku.');
        } else {
            $this->require($slot['starts_at']->gte(now()->startOfMinute()) && $slot['due_at']->gt($slot['starts_at']), 'starts_at', 'Pilih periode peminjaman yang masih berlaku.');
        }

        return DB::transaction(function () use ($borrower, $ids, $data, $slot) {
            $units = $this->lockUnits($ids);
            $conflicts = $this->conflicts($ids, $slot, $borrower->id);
            $this->checkAvailable($units, $conflicts);
            $loan = Borrowing::create([
                'borrower_id' => $borrower->id, 'equipment_unit_id' => $units->first()->id,
                'purpose' => $data['purpose'],
                'notes' => $data['notes'] ?? null, 'status' => 'pending',
            ] + $slot);
            $loan->items()->createMany($units->map(fn (EquipmentUnit $unit) => ['equipment_unit_id' => $unit->id, 'status' => 'pending'])->values()->all());
            $message = "Pengajuan #{$loan->id} berisi ".$units->count().' unit dan menunggu persetujuan.';
            $path = route('borrowings.show', $loan, false);
            ActivityLog::record($borrower, $loan, 'Peminjaman diajukan', null, 'pending');
            InboxNotification::send($borrower->id, "loan:{$loan->id}:submitted", 'Pengajuan berhasil', $message, $path);
            InboxNotification::sendToRoles([UserRole::Petugas], "loan:{$loan->id}:submitted", 'Permintaan peminjaman baru', $message, $path);

            return $loan;
        }, 3);
    }

    public function transition(User $actor, Borrowing $loan, string $action, array $data): void
    {
        $ids = $loan->items()->pluck('equipment_unit_id')->all();
        $this->require($ids !== [], 'unit', 'Detail unit pengajuan tidak tersedia.');

        DB::transaction(function () use ($actor, $loan, $action, $data, $ids) {
            // Lock physical units before headers or details, including for partially overlapping requests.
            $units = $this->lockUnits($ids);
            $loan = Borrowing::query()->lockForUpdate()->findOrFail($loan->id);
            $items = $loan->items()->orderBy('id')->lockForUpdate()->get();
            $loan->setRelation('items', $items);
            $previous = $loan->displayStatus();
            $item = null;

            if (in_array($action, ['handover', 'return', 'release'], true)) {
                $item = isset($data['item_id']) ? $items->find($data['item_id']) : ($items->count() === 1 ? $items->first() : null);
                $this->require($item !== null, 'item_id', 'Tentukan unit yang tercatat dalam pengajuan ini.');
                $unit = $units->get($item->equipment_unit_id);
                [$title, $message] = match ($action) {
                    'handover' => $this->handover($actor, $loan, $item, $unit, $data),
                    'return' => $this->receive($actor, $loan, $item, $unit, $data),
                    'release' => $this->release($loan, $item, $unit),
                };
            } else {
                [$title, $message] = match ($action) {
                    'approve' => $this->approve($actor, $loan, $units, $ids),
                    'reject' => $this->reject($actor, $loan, $data['reason']),
                    'cancel' => $this->cancel($loan),
                };
            }

            $details = $item ? $units->get($item->equipment_unit_id)->code : null;
            ActivityLog::record($actor, $loan, $title, $previous, $loan->displayStatus(), $details);
            $key = $item ? "loan:{$loan->id}:item:{$item->id}:{$action}" : "loan:{$loan->id}:{$action}";
            InboxNotification::send($loan->borrower_id, $key, $title, $message, route('borrowings.show', $loan, false));
        }, 3);
    }

    private function lockUnits(array $ids): Collection
    {
        sort($ids, SORT_NUMERIC);
        $units = collect();
        foreach ($ids as $id) {
            $unit = EquipmentUnit::query()->lockForUpdate()->find($id);
            $this->require($unit !== null, 'unit', "Unit #{$id} tidak ditemukan.");
            $units->put($unit->id, $unit);
        }

        return $units;
    }

    private function conflicts(array $ids, array $slot, ?int $borrower = null, ?int $except = null): array
    {
        return BorrowingItem::whereIn('equipment_unit_id', $ids)
            ->when($except !== null, fn (Builder $items) => $items->where('borrowing_id', '!=', $except))
            ->whereHas('borrowing', fn (Builder $loan) => SchoolSchedule::overlap($loan, $slot))
            ->where(function (Builder $items) use ($borrower) {
                $items->whereIn('status', ['approved', 'borrowed']);
                if ($borrower !== null) {
                    $items->orWhere(fn (Builder $own) => $own->where('status', 'pending')
                        ->whereHas('borrowing', fn (Builder $loan) => $loan->where('borrower_id', $borrower)));
                }
            })->distinct()->pluck('equipment_unit_id')->map(fn ($id) => (int) $id)->all();
    }

    private function checkAvailable(Collection $units, array $conflicts): void
    {
        $blocked = $units->filter(fn (EquipmentUnit $unit) => ! $unit->isAvailable() || in_array($unit->id, $conflicts, true))->pluck('code');
        $this->require($blocked->isEmpty(), 'unit', 'Unit bermasalah: '.$blocked->implode(', ').'. Periksa ketersediaan, jadwal, atau pilihan alat.');
    }

    private function approve(User $actor, Borrowing $loan, Collection $units, array $ids): array
    {
        $this->require($actor->id !== $loan->borrower_id, 'action', 'Petugas tidak dapat menyetujui permintaannya sendiri.');
        $this->require($loan->status === 'pending' && SchoolSchedule::notExpired($loan), 'action', 'Hanya permintaan menunggu dalam periode yang berlaku yang dapat disetujui.');
        $this->checkAvailable($units, $this->conflicts($ids, SchoolSchedule::slots($loan), except: $loan->id));
        $loan->items()->update(['status' => 'approved']);
        $loan->update(['status' => 'approved', 'decided_by' => $actor->id, 'decided_at' => now()]);

        return ['Peminjaman disetujui', 'Semua '.$units->count().' unit disetujui untuk periode yang diminta.'];
    }

    private function reject(User $actor, Borrowing $loan, string $reason): array
    {
        $this->require($loan->status === 'pending', 'action', 'Hanya permintaan menunggu yang bisa ditolak.');
        $loan->items()->update(['status' => 'rejected']);
        $loan->update(['status' => 'rejected', 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $reason]);

        return ['Peminjaman ditolak', $reason];
    }

    private function cancel(Borrowing $loan): array
    {
        $this->require(in_array($loan->status, ['pending', 'approved'], true), 'action', 'Peminjaman ini sudah tidak dapat dibatalkan.');
        $loan->items()->update(['status' => 'cancelled']);
        $loan->update(['status' => 'cancelled']);

        return ['Peminjaman dibatalkan', 'Semua unit dalam pengajuan telah dibatalkan.'];
    }

    private function handover(User $actor, Borrowing $loan, BorrowingItem $item, EquipmentUnit $unit, array $data): array
    {
        $this->require($item->status === 'approved' && SchoolSchedule::canHandover($loan), 'action', 'Serah terima hanya dapat dilakukan pada jadwal yang disetujui.');
        $this->checkAvailable(collect([$unit]), []);
        $this->require($data['condition'] === 'good', 'condition', 'Peralatan yang rusak tidak dapat diserahkan. Catat kerusakannya terlebih dahulu.');
        $item->update([
            'status' => 'borrowed', 'handed_over_by' => $actor->id, 'handed_over_at' => now(),
            'initial_condition' => $data['condition'], 'handover_notes' => $data['notes'] ?? null,
        ]);
        if ($loan->handed_over_at === null) {
            $loan->fill(['handed_over_by' => $actor->id, 'handed_over_at' => $item->handed_over_at, 'initial_condition' => $data['condition']]);
        }
        $loan->status = 'borrowed';
        $loan->save();
        $unit->update(['status' => 'borrowed']);
        ActivityLog::record($actor, $unit, 'Peralatan diserahkan', 'available', 'borrowed');

        return ['Peralatan diserahkan', "Unit {$unit->code} telah diserahkan."];
    }

    private function receive(User $actor, Borrowing $loan, BorrowingItem $item, EquipmentUnit $unit, array $data): array
    {
        $this->require($item->status === 'borrowed' && $unit->status === 'borrowed', 'action', 'Unit ini tidak sedang dipinjam atau sudah dikembalikan.');
        $item->update([
            'status' => 'returned', 'returned_by' => $actor->id, 'returned_at' => now(),
            'return_condition' => $data['condition'], 'return_notes' => $data['notes'] ?? null,
        ]);
        $workflow = app(DamageWorkflow::class);
        if ($data['condition'] !== 'good') {
            $workflow->fromReturn($actor, $loan, $unit, $data['condition'], $data['notes'] ?? null);
        }
        $blocked = $workflow->hasUnresolvedDamage($unit);
        $condition = $blocked && ($data['condition'] === 'good' || $unit->condition === 'major') ? $unit->condition : $data['condition'];
        $unit->update(['condition' => $condition, 'status' => $blocked ? 'repair' : 'available']);
        ActivityLog::record($actor, $unit, 'Peralatan dikembalikan', 'borrowed', $unit->status);

        $this->settle($loan, $item);
        $title = $loan->status === 'returned' ? 'Pengembalian berhasil' : 'Pengembalian sebagian';
        $remaining = $loan->items->where('status', 'borrowed')->count();
        $waiting = $loan->items->where('status', 'approved')->count();

        return [$title, "Unit {$unit->code} sudah kembali. {$remaining} unit masih dipinjam, {$waiting} menunggu serah terima."];
    }

    private function release(Borrowing $loan, BorrowingItem $item, EquipmentUnit $unit): array
    {
        $this->require($item->status === 'approved', 'action', 'Hanya unit yang belum diserahkan yang dapat dibatalkan.');
        $item->update(['status' => 'cancelled']);
        $this->settle($loan);

        return ['Unit batal diserahkan', "Unit {$unit->code} tidak akan diserahkan. Periksa status pengajuan terbaru."];
    }

    private function settle(Borrowing $loan, ?BorrowingItem $lastReturned = null): void
    {
        if ($loan->items->contains('status', 'borrowed') || $loan->items->contains('status', 'approved')) {
            return;
        }
        $last = $lastReturned ?? $loan->items->where('status', 'returned')->sortByDesc('returned_at')->first();
        if ($last === null) {
            $loan->update(['status' => 'cancelled']);

            return;
        }
        $loan->update([
            'status' => 'returned', 'returned_by' => $last->returned_by, 'returned_at' => $last->returned_at,
            'return_condition' => $last->return_condition, 'return_notes' => $last->return_notes,
        ]);
    }

    private function require(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
