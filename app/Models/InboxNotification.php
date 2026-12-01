<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Model;

class InboxNotification extends Model
{
    protected $fillable = ['user_id', 'event_key', 'title', 'message', 'path', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public static function send(int $recipient, string $key, string $title, string $message, ?string $path = null): void
    {
        self::query()->firstOrCreate(
            ['user_id' => $recipient, 'event_key' => $key],
            ['title' => $title, 'message' => $message, 'path' => $path],
        );
    }

    /** @param list<UserRole> $roles */
    public static function sendToRoles(array $roles, string $key, string $title, string $message, ?string $path = null): void
    {
        User::query()->whereIn('role', array_column($roles, 'value'))->select('id')->chunkById(
            100,
            function ($users) use ($key, $title, $message, $path) {
                foreach ($users as $user) {
                    self::send($user->id, $key, $title, $message, $path);
                }
            },
        );
    }
}
