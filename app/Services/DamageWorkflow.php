<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Borrowing;
use App\Models\DamageReport;
use App\Models\EquipmentUnit;
use App\Models\InboxNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DamageWorkflow
{
    public function report(User $actor, array $data, ?string $photo): DamageReport
    {
        return DB::transaction(function () use ($actor, $data, $photo) {
            $loan = isset($data['borrowing_id']) ? Borrowing::findOrFail($data['borrowing_id']) : null;
            if ($actor->role === UserRole::Peminjam) {
                abort_unless($loan && $loan->borrower_id === $actor->id, 404);
            }

            $unitId = $data['equipment_unit_id'] ?? null;
            if ($loan && $unitId === null) {
                $selected = $loan->items()->limit(2)->pluck('equipment_unit_id');
                $this->require($selected->count() === 1, 'equipment_unit_id', 'Pilih unit yang rusak dalam pengajuan ini.');
                $unitId = $selected->first();
            }
            $unit = EquipmentUnit::query()->lockForUpdate()->findOrFail($unitId);
            if ($loan) {
                $loan = Borrowing::query()->lockForUpdate()->findOrFail($loan->id);
                $item = $loan->items()->where('equipment_unit_id', $unit->id)->lockForUpdate()->first();
                $this->require($item && in_array($item->status, ['borrowed', 'returned'], true), 'equipment_unit_id', 'Unit ini harus tercatat dan sudah diterima dalam pengajuan tersebut.');
            }

            $report = DamageReport::create([
                'equipment_unit_id' => $unit->id, 'borrowing_id' => $loan?->id, 'reporter_id' => $actor->id,
                'kind' => $data['kind'], 'description' => $data['description'], 'photo_path' => $photo,
                'reported_at' => now(), 'status' => 'reported',
            ]);
            ActivityLog::record($actor, $report, 'Kerusakan dilaporkan', null, 'reported');
            InboxNotification::sendToRoles([UserRole::Petugas], "damage:{$report->id}:reported", 'Laporan kerusakan baru', "Unit {$unit->code} perlu diperiksa.", route('damage.show', $report, false));

            return $report;
        }, 3);
    }

    public function fromReturn(User $actor, Borrowing $loan, EquipmentUnit $unit, string $condition, ?string $notes): void
    {
        $linked = DamageReport::where('borrowing_id', $loan->id)->where('equipment_unit_id', $unit->id)
            ->whereIn('status', ['confirmed', 'follow_up'])->first();
        if ($linked) {
            ActivityLog::record($actor, $linked, 'Kerusakan kembali tercatat saat pengembalian', details: $notes);

            return;
        }

        $report = DamageReport::create([
            'equipment_unit_id' => $unit->id, 'borrowing_id' => $loan->id, 'reporter_id' => $actor->id,
            'kind' => 'Kerusakan saat pengembalian',
            'description' => $notes ?: 'Kerusakan dicatat saat petugas memeriksa pengembalian.',
            'reported_at' => now(), 'status' => 'confirmed', 'inspected_by' => $actor->id,
            'inspected_at' => now(), 'confirmed_condition' => $condition, 'inspection_notes' => $notes,
        ]);
        ActivityLog::record($actor, $report, 'Kerusakan dikonfirmasi saat pengembalian', null, 'confirmed', $notes);
        $this->notifyConfirmed($report, $unit);
    }

    public function inspect(User $actor, DamageReport $report, string $action, array $data): void
    {
        DB::transaction(function () use ($actor, $report, $action, $data) {
            $unit = EquipmentUnit::query()->lockForUpdate()->findOrFail($report->equipment_unit_id);
            $report = DamageReport::query()->lockForUpdate()->findOrFail($report->id);
            $previous = $report->status;

            $newStatus = match ($action) {
                'start' => 'inspection',
                'confirm' => 'confirmed',
                'reject' => 'rejected',
            };
            $this->require($previous === ($action === 'start' ? 'reported' : 'inspection'), 'action', 'Laporan tidak berada pada tahap pemeriksaan yang sesuai.');
            $report->update([
                'status' => $newStatus, 'inspected_by' => $actor->id,
                'inspected_at' => $action === 'start' ? null : now(),
                'inspection_notes' => $data['notes'] ?? null, 'confirmed_condition' => $data['condition'] ?? null,
            ]);

            if ($newStatus === 'confirmed') {
                $status = $unit->status === 'available' ? 'repair' : $unit->status;
                $condition = $unit->condition === 'major' ? 'major' : $data['condition'];
                ActivityLog::record($actor, $unit, 'Kondisi kerusakan unit diverifikasi', $unit->status, $status);
                $unit->update(['condition' => $condition, 'status' => $status]);
                $this->notifyConfirmed($report, $unit);
            }

            ActivityLog::record($actor, $report, 'Pemeriksaan laporan: '.DamageReport::STATUSES[$newStatus], $previous, $newStatus, $data['notes'] ?? null);
        }, 3);
    }

    public function hasUnresolvedDamage(EquipmentUnit $unit): bool
    {
        return DamageReport::where('equipment_unit_id', $unit->id)->whereIn('status', ['confirmed', 'follow_up'])->exists();
    }

    private function notifyConfirmed(DamageReport $report, EquipmentUnit $unit): void
    {
        InboxNotification::sendToRoles(
            [UserRole::Admin, UserRole::KepalaSekolah],
            "damage:{$report->id}:confirmed", 'Kerusakan alat terverifikasi',
            "Kerusakan unit {$unit->code} telah dikonfirmasi dan memerlukan tindak lanjut.", route('damage.show', $report, false),
        );
    }

    private function require(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
