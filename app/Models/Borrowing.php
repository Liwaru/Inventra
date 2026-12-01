<?php

namespace App\Models;

use App\Support\SchoolSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Borrowing extends Model
{
    public const STATUSES = [
        'pending' => 'Menunggu Persetujuan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan', 'borrowed' => 'Sedang Dipinjam', 'returned' => 'Dikembalikan',
    ];

    public const DISPLAY_STATUSES = self::STATUSES + [
        'partial_handover' => 'Serah Terima Sebagian',
        'partial_return' => 'Sebagian Dikembalikan',
    ];

    protected $fillable = [
        'borrower_id', 'equipment_unit_id', 'purpose', 'starts_at', 'due_at', 'notes', 'status',
        'decided_by', 'decided_at', 'decision_note', 'handed_over_by', 'handed_over_at', 'initial_condition',
        'returned_by', 'returned_at', 'return_condition', 'return_notes',
        'school_date', 'start_session', 'end_session', 'session_schedule',
    ];

    protected $casts = [
        'starts_at' => 'datetime', 'due_at' => 'datetime', 'decided_at' => 'datetime',
        'handed_over_at' => 'datetime', 'returned_at' => 'datetime',
        'school_date' => 'date', 'start_session' => 'integer', 'end_session' => 'integer', 'session_schedule' => 'array',
    ];

    public function setSchoolDateAttribute(mixed $value): void
    {
        $this->attributes['school_date'] = $value === null ? null : $this->asDateTime($value)->toDateString();
    }

    public function items(): HasMany
    {
        return $this->hasMany(BorrowingItem::class);
    }

    public function damageReports(): HasMany
    {
        return $this->hasMany(DamageReport::class);
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(User::class, 'borrower_id')->withTrashed();
    }

    public function decisionOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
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
        return $query->whereHas('items', fn (Builder $items) => $items->late());
    }

    public function isLate(): bool
    {
        return $this->items->contains(fn (BorrowingItem $item) => $item->isLate($this));
    }

    public function scheduleStatus(): ?string
    {
        return $this->status === 'borrowed' && ! $this->items->contains('status', 'borrowed')
            ? SchoolSchedule::statusFor($this, 'approved')
            : SchoolSchedule::statusFor($this, $this->status);
    }

    public function displayStatus(): string
    {
        if ($this->status !== 'borrowed') {
            return $this->status;
        }

        if ($this->items->contains('status', 'returned')) {
            return 'partial_return';
        }

        return $this->items->contains('status', 'approved') ? 'partial_handover' : 'borrowed';
    }

    public function scopeWithDisplayStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'partial_return' => $query->where('status', 'borrowed')->whereHas('items', fn (Builder $items) => $items->where('status', 'returned')),
            'partial_handover' => $query->where('status', 'borrowed')
                ->whereHas('items', fn (Builder $items) => $items->where('status', 'approved'))
                ->whereDoesntHave('items', fn (Builder $items) => $items->where('status', 'returned')),
            'borrowed' => $query->where('status', 'borrowed')
                ->whereDoesntHave('items', fn (Builder $items) => $items->whereIn('status', ['approved', 'returned'])),
            default => $query->where('status', $status),
        };
    }
}
