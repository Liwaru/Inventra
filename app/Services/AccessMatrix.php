<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AccessMatrix
{
    // Module, action, default roles, eligible roles. Null eligibility makes an action fixed.
    public const RULES = [
        'view-inventory' => ['Inventaris', 'Lihat', ['admin', 'petugas', 'kepala_sekolah'], ['admin', 'petugas', 'kepala_sekolah']],
        'manage-inventory' => ['Inventaris', 'Kelola katalog internal', ['admin'], ['admin']],
        'add-inventory' => ['Inventaris', 'Tambah', ['admin'], ['admin']],
        'edit-inventory' => ['Inventaris', 'Edit', ['admin'], ['admin']],
        'archive-inventory' => ['Inventaris', 'Hapus', ['admin'], ['admin']],
        'add-taxonomy' => ['Kategori dan jenis', 'Tambah', ['admin'], ['admin']],
        'edit-taxonomy' => ['Kategori dan jenis', 'Edit', ['admin'], ['admin']],
        'archive-taxonomy' => ['Kategori dan jenis', 'Hapus', ['admin'], ['admin']],
        'use-catalog' => ['Katalog', 'Lihat dan ajukan', ['peminjam'], ['peminjam']],
        'manage-borrowings' => ['Peminjaman', 'Proses pengajuan dan unit', ['petugas'], ['petugas']],
        'inspect-equipment' => ['Kerusakan', 'Periksa', ['petugas'], ['petugas']],
        'file-damage' => ['Kerusakan', 'Tambah', ['peminjam', 'petugas'], ['peminjam', 'petugas']],
        'manage-repairs' => ['Perbaikan', 'Kelola', ['admin', 'petugas'], ['admin', 'petugas']],
        'view-reports' => ['Laporan operasional', 'Lihat', ['admin', 'kepala_sekolah'], ['admin', 'kepala_sekolah']],
        'view-inventory-report' => ['Laporan inventaris', 'Lihat', ['kepala_sekolah'], ['admin', 'kepala_sekolah']],
        'export-reports' => ['Laporan', 'Ekspor dan cetak', ['admin', 'kepala_sekolah'], ['admin', 'kepala_sekolah']],
        'manage-users' => ['Pengguna', 'Lihat, tambah, edit, hapus', ['admin'], null],
        'manage-access' => ['Hak akses', 'Kelola izin', ['admin'], null],
        'manage-school-sessions' => ['Jadwal sesi', 'Ubah jam', ['admin'], null],
        'restore-data' => ['Pemulihan', 'Lihat dan pulihkan', ['admin'], null],
    ];

    private ?array $overrides = null;

    public function allows(User $user, string $ability): bool
    {
        return $user->role !== null && ! $user->trashed() && $this->allowedFor($user->role->value, $ability);
    }

    public function allowedFor(string $role, string $ability): bool
    {
        [, , $defaults, $eligible] = self::RULES[$ability];
        if ($eligible === null || ! in_array($role, $eligible, true)) {
            return in_array($role, $defaults, true);
        }
        $this->overrides ??= DB::table('role_permissions')->get()->groupBy('role')
            ->map(fn ($rows) => $rows->pluck('allowed', 'ability')->all())->all();

        return (bool) ($this->overrides[$role][$ability] ?? in_array($role, $defaults, true));
    }

    public function forget(): void
    {
        $this->overrides = null;
    }
}
