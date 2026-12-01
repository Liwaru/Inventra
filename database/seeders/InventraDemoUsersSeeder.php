<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class InventraDemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Akun demo Inventra hanya dapat dibuat di environment local.');
        }

        $accounts = [
            [UserRole::Peminjam, 'peminjam', 'peminjam@inventra.test'],
            [UserRole::Petugas, 'petugas', 'petugas@inventra.test'],
            [UserRole::Admin, 'admin', 'admin@inventra.test'],
            [UserRole::KepalaSekolah, 'kepala sekolah', 'kepalasekolah@inventra.test'],
        ];

        DB::transaction(function () use ($accounts) {
            foreach ($accounts as [$role, $username, $email]) {
                $password = $username;
                $existing = User::query()->where('username', $username)->orWhere('email', $email)->first();

                if ($existing) {
                    if ($existing->username !== $username || $existing->email !== $email
                        || $existing->role !== $role || ! Hash::check($password, $existing->password)) {
                        throw new RuntimeException("Akun {$username} sudah ada dengan data berbeda. Periksa akun sebelum menjalankan seeder lagi.");
                    }

                    continue;
                }

                $user = new User([
                    'name' => $role->label(),
                    'username' => $username,
                    'email' => $email,
                    'password' => Hash::make($password),
                ]);
                $user->role = $role;
                $user->save();
            }
        });
    }
}
