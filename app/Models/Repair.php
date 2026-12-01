<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Repair extends Model
{
    public const STATUSES = [
        'waiting' => 'Menunggu Penanganan', 'repairing' => 'Sedang Diperbaiki',
        'inspection' => 'Menunggu Pemeriksaan', 'done' => 'Selesai', 'irreparable' => 'Tidak Dapat Diperbaiki',
    ];

    protected $fillable = [
        'damage_report_id', 'assignee_id', 'problem', 'work_done', 'notes', 'cost', 'status',
        'started_at', 'completed_at', 'inspector_id', 'inspected_at', 'inspection_notes',
    ];

    protected $casts = [
        'started_at' => 'datetime', 'completed_at' => 'datetime', 'inspected_at' => 'datetime', 'cost' => 'decimal:2',
    ];

    public function report(): BelongsTo
    {
        return $this->belongsTo(DamageReport::class, 'damage_report_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
