<?php

namespace App\Domain\Program\Enums;

/** Stage of one Pelatihan Sekolah Mantap programme. */
enum StatusProgram: string
{
    case MenungguKoordinasi = 'menunggu_koordinasi';
    case Koordinasi = 'koordinasi';
    case MenungguPenjadwalan = 'menunggu_penjadwalan';
    case Terjadwal = 'terjadwal';
    case Berlangsung = 'berlangsung';
    case Selesai = 'selesai';

    public function label(): string
    {
        return match ($this) {
            self::MenungguKoordinasi => 'Menunggu Koordinasi',
            self::Koordinasi => 'Koordinasi',
            self::MenungguPenjadwalan => 'Menunggu Penjadwalan',
            self::Terjadwal => 'Terjadwal',
            self::Berlangsung => 'Berlangsung',
            self::Selesai => 'Selesai',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::MenungguKoordinasi => 'gray',
            self::Koordinasi, self::Berlangsung => 'warning',
            self::MenungguPenjadwalan => 'danger',
            self::Terjadwal => 'info',
            self::Selesai => 'success',
        };
    }

    /** The mentor may still send (or correct) the coordination report. */
    public function menerimaLaporanKoordinasi(): bool
    {
        return in_array($this, [self::MenungguKoordinasi, self::Koordinasi, self::MenungguPenjadwalan], true);
    }

    /** Admin Pusat may set or extend the official schedule: only after the school confirmed. */
    public function dapatDijadwalkan(): bool
    {
        return in_array($this, [self::MenungguPenjadwalan, self::Terjadwal, self::Berlangsung, self::Selesai], true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
