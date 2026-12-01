<?php

namespace App\Models;

use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EquipmentUnit extends Model
{
    use SoftDeletes;

    public const CONDITIONS = ['good' => 'Baik', 'minor' => 'Rusak Ringan', 'major' => 'Rusak Berat'];

    public const STATUSES = ['available' => 'Tersedia', 'borrowed' => 'Dipinjam', 'repair' => 'Dalam Perbaikan', 'inactive' => 'Tidak Aktif'];

    protected $fillable = [
        'equipment_type_id', 'code', 'serial_number', 'description', 'photo_path',
        'location', 'condition', 'status', 'recorded_on', 'notes',
    ];

    protected $casts = ['recorded_on' => 'date'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(EquipmentType::class, 'equipment_type_id')->withTrashed();
    }

    public function isAvailable(): bool
    {
        return $this->status === 'available' && $this->condition === 'good';
    }

    public function borrowings(): BelongsToMany
    {
        return $this->belongsToMany(Borrowing::class, 'borrowing_items')->withPivot('status');
    }

    public function damageReports(): HasMany
    {
        return $this->hasMany(DamageReport::class);
    }

    public function canDeactivate(): bool
    {
        return in_array($this->status, ['available', 'repair'], true)
            && ! $this->hasCurrentApproval()
            && ! $this->damageReports()->whereIn('status', ['inspection', 'confirmed', 'follow_up'])->exists();
    }

    public function hasCurrentApproval(): bool
    {
        return $this->borrowings()->wherePivot('status', 'approved')->where(fn ($rows) => $rows->where('due_at', '>', now())
            ->orWhere(fn ($dates) => $dates->whereNull('due_at')->where('school_date', '>=', today(SchoolTime::ZONE)->toDateString())))->exists();
    }
}
