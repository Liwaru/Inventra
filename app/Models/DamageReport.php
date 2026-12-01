<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DamageReport extends Model
{
    public const STATUSES = [
        'reported' => 'Dilaporkan', 'inspection' => 'Dalam Pemeriksaan', 'confirmed' => 'Terkonfirmasi',
        'rejected' => 'Ditolak karena tidak terbukti', 'follow_up' => 'Ditindaklanjuti', 'completed' => 'Selesai',
    ];

    protected $fillable = [
        'equipment_unit_id', 'borrowing_id', 'reporter_id', 'kind', 'description', 'reported_at',
        'photo_path', 'status', 'inspected_by', 'inspected_at', 'confirmed_condition', 'inspection_notes',
    ];

    protected $casts = ['reported_at' => 'datetime', 'inspected_at' => 'datetime'];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(EquipmentUnit::class, 'equipment_unit_id')->withTrashed();
    }

    public function borrowing(): BelongsTo
    {
        return $this->belongsTo(Borrowing::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id')->withTrashed();
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by')->withTrashed();
    }

    public function repairs(): HasMany
    {
        return $this->hasMany(Repair::class);
    }
}
