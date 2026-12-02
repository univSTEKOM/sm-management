<?php

namespace App\Domain\Shared\Enums;

enum Role: string
{
    case Superadmin = 'superadmin';
    case AdminPusat = 'admin_pusat';
    case AdminCabang = 'admin_cabang';
    case Mentor = 'mentor';
    // Owner decision 1 Dec 2026: processes certificates (Pengelolaan Sertifikat) only.
    case AdminSertifikat = 'admin_sertifikat';

    public function label(): string
    {
        return match ($this) {
            self::Superadmin => 'Superadmin',
            self::AdminPusat => 'Admin Pusat',
            self::AdminCabang => 'Admin Cabang',
            self::Mentor => 'Mentor',
            self::AdminSertifikat => 'Admin Sertifikat',
        };
    }

    public function isAdmin(): bool
    {
        return $this !== self::Mentor;
    }

    /** Filament panel of this role (TD-12 revisi: one panel per role). */
    public function panelId(): string
    {
        return match ($this) {
            self::Superadmin => 'superadmin',
            self::AdminPusat => 'pusat',
            self::AdminCabang => 'cabang',
            self::Mentor => 'mentor',
            self::AdminSertifikat => 'sertifikat',
        };
    }
}
