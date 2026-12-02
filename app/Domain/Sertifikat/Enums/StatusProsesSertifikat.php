<?php

namespace App\Domain\Sertifikat\Enums;

/**
 * Processing stage of one certificate record (Pengelolaan Sertifikat). Since 2 Dec 2026 every step
 * follows the data, never a manual choice: Menunggu Rekap Presensi → Rekap Presensi Tersedia (first
 * recap upload by Superadmin) → Sertifikat Sedang Diproses (first download of the current recap by
 * Admin Sertifikat) → Sertifikat Tersedia (SPS link saved by Admin Sertifikat).
 */
enum StatusProsesSertifikat: string
{
    case MenungguRekap = 'menunggu_rekap';
    case RekapTersedia = 'rekap_tersedia';
    case Diproses = 'diproses';
    case Tersedia = 'tersedia';

    public function label(): string
    {
        return match ($this) {
            self::MenungguRekap => 'Menunggu Rekap Presensi',
            self::RekapTersedia => 'Rekap Presensi Tersedia',
            self::Diproses => 'Sertifikat Sedang Diproses',
            self::Tersedia => 'Sertifikat Tersedia',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::MenungguRekap => 'gray',
            self::RekapTersedia => 'info',
            self::Diproses => 'warning',
            self::Tersedia => 'success',
        };
    }

    public function urutan(): int
    {
        return match ($this) {
            self::MenungguRekap => 1,
            self::RekapTersedia => 2,
            self::Diproses => 3,
            self::Tersedia => 4,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
