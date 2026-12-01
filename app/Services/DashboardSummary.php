<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\DamageReport;
use App\Models\EquipmentUnit;
use App\Models\InboxNotification;
use App\Models\Repair;
use App\Models\User;
use App\Support\SchoolSchedule;
use App\Support\SchoolTime;

class DashboardSummary
{
    public function data(User $user): array
    {
        $loans = Borrowing::query()->when($user->role === UserRole::Peminjam, fn ($rows) => $rows->where('borrower_id', $user->id));
        $active = (clone $loans)->whereHas('items', fn ($items) => $items->where('status', 'borrowed'));
        $activeUnits = BorrowingItem::where('status', 'borrowed')->whereIn('borrowing_id', (clone $loans)->select('id'));
        $pending = (clone $loans)->where('status', 'pending');
        $clock = now(SchoolTime::ZONE);
        $day = $clock->copy()->startOfDay();
        $units = EquipmentUnit::query();
        $damageCount = DamageReport::whereIn('status', ['reported', 'inspection', 'confirmed', 'follow_up'])->count();
        $unread = InboxNotification::where('user_id', $user->id)->whereNull('read_at')->count();

        $metrics = match ($user->role) {
            UserRole::Peminjam => [
                'Total peminjaman saya' => (clone $loans)->count(),
                'Peminjaman aktif' => (clone $active)->count(),
                'Unit sedang dipinjam' => (clone $activeUnits)->count(),
                'Menunggu persetujuan' => (clone $pending)->count(),
                'Sudah dikembalikan' => (clone $loans)->where('status', 'returned')->count(),
                'Notifikasi belum dibaca' => $unread,
            ],
            UserRole::Petugas => [
                'Menunggu persetujuan' => (clone $pending)->count(),
                'Peminjaman aktif' => (clone $active)->count(),
                'Unit sedang dipinjam' => (clone $activeUnits)->count(),
                'Unit belum kembali dan terlambat' => (clone $activeUnits)->late()->count(),
                'Unit dikembalikan hari ini' => BorrowingItem::where('status', 'returned')->where('returned_at', '>=', $day->copy()->utc())
                    ->where('returned_at', '<', $day->copy()->addDay()->utc())->count(),
                'Laporan kerusakan terbuka' => $damageCount,
                'Menunggu pemeriksaan kelayakan' => Repair::where('status', 'inspection')->count(),
                'Dijadwalkan kembali hari ini' => BorrowingItem::query()->awaitingScheduledReturn()
                    ->whereHas('borrowing', fn ($loan) => SchoolSchedule::dueDate($loan, '=', $day->toDateString()))->count(),
            ],
            UserRole::Admin, UserRole::KepalaSekolah => [
                'Total inventaris' => (clone $units)->count(),
                'Alat tersedia' => (clone $units)->where('status', 'available')->count(),
                'Unit sedang dipinjam' => (clone $activeUnits)->count(),
                'Alat rusak' => (clone $units)->whereIn('condition', ['minor', 'major'])->count(),
                'Alat dalam perbaikan' => (clone $units)->where('status', 'repair')->count(),
                'Peminjaman aktif' => (clone $active)->count(),
                'Laporan kerusakan terbuka' => $damageCount,
            ],
        };
        if ($user->role === UserRole::Admin) {
            $metrics['Total pengguna'] = User::count();
        }
        if ($user->role === UserRole::KepalaSekolah) {
            $metrics['Perbaikan aktif'] = Repair::whereIn('status', ['waiting', 'repairing', 'inspection'])->count();
        }

        $oversight = in_array($user->role, [UserRole::Admin, UserRole::KepalaSekolah], true);
        $sessions = $user->role === UserRole::Petugas ? SchoolSchedule::sessions() : [];

        return [
            'metrics' => $metrics,
            'today' => $day->toDateString(),
            'sessionReturns' => $sessions ? BorrowingItem::query()->awaitingScheduledReturn()
                ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
                ->where('borrowings.school_date', $day->toDateString())
                ->selectRaw('end_session, COUNT(*) AS total')->groupBy('end_session')->pluck('total', 'end_session') : collect(),
            'currentSession' => $sessions ? SchoolSchedule::currentSession($clock, $sessions) : null,
            'schoolBreak' => $sessions && SchoolSchedule::inBreak($clock, $sessions),
            'recentLoans' => $loans->with(['items.unit.type', 'borrower'])->latest('id')->limit(5)->get(),
            'recentDamage' => $oversight ? DamageReport::with('unit')->latest('id')->limit(5)->get() : collect(),
            'recentRepairs' => $oversight ? Repair::with('report.unit')->latest('id')->limit(5)->get() : collect(),
            'activities' => $oversight ? ActivityLog::with('actor')->latest('id')->limit(8)->get() : collect(),
            'trend' => $user->role === UserRole::KepalaSekolah ? $this->monthlyTrend() : [],
        ];
    }

    private function monthlyTrend(): array
    {
        $month = now(SchoolTime::ZONE)->toImmutable()->startOfMonth()->subMonths(5);
        $trend = [];
        for ($offset = 0; $offset < 6; $offset++) {
            $start = $month->addMonths($offset);
            $trend[$start->format('m/Y')] = Borrowing::where('created_at', '>=', $start->utc())
                ->where('created_at', '<', $start->addMonth()->utc())->count();
        }

        return $trend;
    }
}
