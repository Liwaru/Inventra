<?php

namespace App\Models;

use App\Support\SchoolSchedule;
use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BorrowingItem extends Model
{
    protected $fillable = [
        'equipment_unit_id', 'status', 'handed_over_by', 'handed_over_at', 'initial_condition',
        'handover_notes', 'returned_by', 'returned_at', 'return_condition', 'return_notes',
    ];

    protected $casts = ['handed_over_at' => 'datetime', 'returned_at' => 'datetime'];

    public function borrowing(): BelongsTo
    {
        return $this->belongsTo(Borrowing::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(EquipmentUnit::class, 'equipment_unit_id')->withTrashed();
    }

    public function handoverOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_over_by')->withTrashed();
    }

    public function returnOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by')->withTrashed();
    }

    public function scopeLate(Builder $query): Builder
    {
        return $query->where('status', 'borrowed')
            ->whereHas('borrowing', fn (Builder $loan) => $loan->where(fn (Builder $due) => $due
                ->where('due_at', '<', now())
                ->orWhere(fn (Builder $date) => $date->whereNull('due_at')->where('school_date', '<', today(SchoolTime::ZONE)->toDateString()))));
    }

    public function scopeWithLateHistory(Builder $query): Builder
    {
        return $query->where(fn (Builder $items) => $items->where(fn (Builder $active) => $active->late())
            ->orWhere(fn (Builder $returned) => $returned->where('status', 'returned')
                ->whereHas('borrowing', fn (Builder $loan) => $loan->where(fn (Builder $due) => $due
                    ->whereColumn('borrowing_items.returned_at', '>', 'borrowings.due_at')
                    ->orWhere(fn (Builder $date) => $date->whereNull('due_at')
                        ->whereRaw(SchoolSchedule::localReturnDateSql($date).' > borrowings.school_date'))))));
    }

    public function scopeAwaitingScheduledReturn(Builder $query): Builder
    {
        return $query->where(fn (Builder $items) => $items->where('borrowing_items.status', 'borrowed')
            ->orWhere(fn (Builder $approved) => $approved->where('borrowing_items.status', 'approved')
                ->whereHas('borrowing', fn (Builder $loan) => $loan->where(fn (Builder $due) => $due->where('due_at', '>', now())
                    ->orWhere(fn (Builder $date) => $date->whereNull('due_at')->where('school_date', '>=', today(SchoolTime::ZONE)->toDateString()))))));
    }

    public function isLate(Borrowing $loan): bool
    {
        return $this->status === 'borrowed' && SchoolSchedule::late($loan, now());
    }

    public function wasReturnedLate(Borrowing $loan): bool
    {
        return $this->status === 'returned' && $this->returned_at !== null && SchoolSchedule::late($loan, $this->returned_at);
    }
}
