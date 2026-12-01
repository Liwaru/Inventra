<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\DamageReport;
use App\Models\EquipmentUnit;
use App\Models\InboxNotification;
use App\Models\Repair;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RepairWorkflow
{
    public function assign(User $actor, DamageReport $report, array $data): Repair
    {
        return DB::transaction(function () use ($actor, $report, $data) {
            $unit = EquipmentUnit::query()->lockForUpdate()->findOrFail($report->equipment_unit_id);
            $report = DamageReport::query()->lockForUpdate()->findOrFail($report->id);
            $this->require($report->status === 'confirmed' && $unit->status !== 'borrowed', 'repair', 'Perbaikan memerlukan laporan terkonfirmasi dan unit yang sudah dikembalikan.');
            $active = Repair::whereHas('report', fn ($query) => $query->where('equipment_unit_id', $unit->id))
                ->whereIn('status', ['waiting', 'repairing', 'inspection'])->exists();
            $this->require(! $active, 'repair', 'Selesaikan perbaikan unit yang masih aktif sebelum menambah tindak lanjut.');

            $repair = $report->repairs()->create($data + ['status' => 'waiting']);
            $report->update(['status' => 'follow_up']);
            ActivityLog::record($actor, $report, 'Tindak lanjut ditugaskan', 'confirmed', 'follow_up');
            ActivityLog::record($actor, $repair, 'Penugasan perbaikan dibuat', null, 'waiting');
            InboxNotification::send($repair->assignee_id, "repair:{$repair->id}:assigned", 'Penugasan perbaikan', "Anda ditugaskan menindaklanjuti unit {$unit->code}.", route('repairs.show', $repair, false));

            return $repair;
        }, 3);
    }

    public function advance(User $actor, Repair $repair, string $action, array $data): void
    {
        $subject = $repair->report;

        DB::transaction(function () use ($actor, $repair, $subject, $action, $data) {
            $unit = EquipmentUnit::query()->lockForUpdate()->findOrFail($subject->equipment_unit_id);
            $report = DamageReport::query()->lockForUpdate()->findOrFail($subject->id);
            $repair = Repair::query()->lockForUpdate()->findOrFail($repair->id);
            $before = $repair->status;

            $expected = match ($action) {
                'assign' => ['waiting', 'repairing'],
                'start' => ['waiting'],
                'submit' => ['repairing'],
                'pass', 'fail', 'irreparable' => ['inspection'],
            };
            $this->require(in_array($before, $expected, true) && $report->status === 'follow_up', 'action', 'Perbaikan tidak berada pada tahap yang sesuai.');

            $updates = match ($action) {
                'assign' => $data,
                'start' => ['status' => 'repairing', 'started_at' => now()],
                'submit' => $data + ['status' => 'inspection'],
                'pass' => $this->inspection($actor, $data, 'done'),
                'fail' => $this->inspection($actor, $data, 'repairing'),
                'irreparable' => $this->inspection($actor, $data, 'irreparable'),
            };
            $repair->update($updates);
            if ($action === 'assign') {
                InboxNotification::send($repair->assignee_id, "repair:{$repair->id}:assigned", 'Penugasan perbaikan', "Anda ditugaskan menindaklanjuti unit {$unit->code}.", route('repairs.show', $repair, false));
            }
            ActivityLog::record($actor, $repair, $action === 'fail' ? 'Pemeriksaan: alat belum layak' : ($action === 'assign' ? 'Penanggung jawab diperbarui' : Repair::STATUSES[$repair->status]), $before, $repair->status, $data['inspection_notes'] ?? null);

            if (in_array($action, ['pass', 'irreparable'], true)) {
                $report->update(['status' => 'completed']);
                ActivityLog::record($actor, $report, 'Tindak lanjut diselesaikan', 'follow_up', 'completed');
            }
            if ($action === 'pass' && ! app(DamageWorkflow::class)->hasUnresolvedDamage($unit)) {
                $status = $unit->status === 'inactive' ? 'inactive' : 'available';
                ActivityLog::record($actor, $unit, 'Unit dinyatakan layak setelah pemeriksaan', $unit->status, $status);
                $unit->update(['condition' => 'good', 'status' => $status]);
            }
            if (in_array($action, ['start', 'pass', 'irreparable'], true)) {
                $title = match ($action) {
                    'start' => 'Perbaikan dimulai',
                    'pass' => 'Perbaikan selesai',
                    'irreparable' => 'Alat dinyatakan tidak dapat diperbaiki',
                };
                InboxNotification::sendToRoles([UserRole::Admin, UserRole::KepalaSekolah], "repair:{$repair->id}:{$action}", $title, "Perkembangan penanganan unit {$unit->code}.", route('repairs.show', $repair, false));
            }
        }, 3);
    }

    private function inspection(User $actor, array $data, string $status): array
    {
        return $data + [
            'status' => $status, 'inspector_id' => $actor->id, 'inspected_at' => now(),
            'completed_at' => $status === 'repairing' ? null : now(),
        ];
    }

    private function require(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
