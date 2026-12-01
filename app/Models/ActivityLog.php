<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $fillable = ['actor_id', 'subject', 'subject_id', 'event', 'previous_status', 'new_status', 'details'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    public static function record(User $actor, Model $subject, string $event, ?string $from = null, ?string $to = null, ?string $details = null): self
    {
        return self::create([
            'actor_id' => $actor->id,
            'subject' => class_basename($subject),
            'subject_id' => $subject->id,
            'event' => $event,
            'previous_status' => $from,
            'new_status' => $to,
            'details' => $details,
        ]);
    }
}
