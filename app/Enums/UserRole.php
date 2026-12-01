<?php

namespace App\Enums;

enum UserRole: string
{
    case Peminjam = 'peminjam';
    case Petugas = 'petugas';
    case Admin = 'admin';
    case KepalaSekolah = 'kepala_sekolah';

    public function label(): string
    {
        return match ($this) {
            self::Peminjam => 'Peminjam',
            self::Petugas => 'Petugas',
            self::Admin => 'Admin',
            self::KepalaSekolah => 'Kepala Sekolah',
        };
    }

    public function dashboardRoute(): string
    {
        return 'dashboard.'.$this->value;
    }
}
