<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Borrowing;
use App\Models\InboxNotification;
use App\Models\User;
use App\Support\SchoolSchedule;
use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Builder;

class BorrowingReminders
{
    public function forUser(User $user): void
    {
        if ($user->role === UserRole::Peminjam) {
            $this->due()->where('borrower_id', $user->id)->chunkById(100, function ($loans) use ($user) {
                foreach ($loans as $loan) {
                    $this->borrower($loan, $user->id);
                }
            });
        } elseif ($user->role === UserRole::Petugas) {
            $this->due()->chunkById(100, function ($loans) use ($user) {
                foreach ($loans as $loan) {
                    $this->officer($loan, $user->id);
                }
            });
        }
    }

    public function run(): void
    {
        $officers = User::where('role', UserRole::Petugas->value)->pluck('id');
        $this->due()->chunkById(100, function ($loans) use ($officers) {
            foreach ($loans as $loan) {
                $this->borrower($loan, $loan->borrower_id);
                foreach ($officers as $id) {
                    $this->officer($loan, $id);
                }
            }
        });
    }

    private function due(): Builder
    {
        return Borrowing::withCount(['items as outstanding_units' => fn (Builder $items) => $items->where('status', 'borrowed')])
            ->whereHas('items', fn (Builder $items) => $items->where('status', 'borrowed'))
            ->where(fn (Builder $due) => $due->where('due_at', '<=', now()->addDay())
                ->orWhere(fn (Builder $date) => $date->whereNull('due_at')->where('school_date', '<=', today(SchoolTime::ZONE)->addDay()->toDateString())));
    }

    private function borrower(Borrowing $loan, int $id): void
    {
        $late = SchoolSchedule::late($loan, now());
        InboxNotification::send(
            $id, "loan:{$loan->id}:reminder:".($late ? 'late' : 'due'),
            $late ? 'Pengembalian telah melewati jadwal' : 'Pengingat pengembalian',
            "Pengajuan #{$loan->id} masih memiliki {$loan->outstanding_units} unit yang perlu dikembalikan.", route('borrowings.show', $loan, false),
        );
    }

    private function officer(Borrowing $loan, int $id): void
    {
        InboxNotification::send(
            $id, "loan:{$loan->id}:return-inspection", 'Pengembalian perlu diperiksa',
            "Periksa {$loan->outstanding_units} unit pada pengajuan #{$loan->id} yang mendekati jadwal kembali atau terlambat.", route('borrowings.show', $loan, false),
        );
    }
}
