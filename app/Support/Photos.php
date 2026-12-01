<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class Photos
{
    public const RULES = ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'];

    public static function store(?UploadedFile $file, string $field = 'photo'): ?string
    {
        if ($file === null) {
            return null;
        }

        $path = $file->store('inventra/photos', 'local');

        if ($path === false) {
            throw ValidationException::withMessages([$field => 'Foto gagal disimpan. Silakan coba lagi.']);
        }

        return $path;
    }

    public static function response(?string $path): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, headers: ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
