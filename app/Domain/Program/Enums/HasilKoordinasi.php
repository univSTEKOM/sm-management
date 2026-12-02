<?php

namespace App\Domain\Program\Enums;

/**
 * Outcome of the mentor's coordination with the school (owner decision 2 Dec 2026). It is the
 * conclusion of the coordination, kept apart from the activity log. Only "Bersedia" lets Admin
 * Pusat schedule the programme (Menunggu Penjadwalan); every other outcome keeps it in
 * Koordinasi for Admin Pusat to follow up, as the earlier "belum bersedia" did.
 */
enum HasilKoordinasi: string
{
    case Bersedia = 'bersedia';
    case MintaPerubahanJadwal = 'minta_perubahan_jadwal';
    case BelumPasti = 'belum_pasti';
    case TidakDapatMelanjutkan = 'tidak_dapat_melanjutkan';

    public function label(): string
    {
        return match ($this) {
            self::Bersedia => 'Sekolah bersedia mengikuti program',
            self::MintaPerubahanJadwal => 'Sekolah meminta perubahan jadwal',
            self::BelumPasti => 'Sekolah belum memberikan kepastian',
            self::TidakDapatMelanjutkan => 'Sekolah tidak dapat melanjutkan program',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Bersedia => 'success',
            self::MintaPerubahanJadwal => 'warning',
            self::BelumPasti => 'gray',
            self::TidakDapatMelanjutkan => 'danger',
        };
    }

    public function bersedia(): bool
    {
        return $this === self::Bersedia;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $h) => [$h->value => $h->label()])->all();
    }
}
