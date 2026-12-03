<?php

namespace App\Filament\Mentor\Support;

use App\Domain\Jadwal\Models\Kegiatan;

/** One row of the agenda or history on Kegiatan Saya: a programme group or one initial training. */
final class ItemAgenda
{
    private function __construct(
        public readonly string $tanggal,
        public readonly ?KelompokSesi $kelompok,
        public readonly ?Kegiatan $kegiatan,
    ) {}

    public static function program(KelompokSesi $kelompok, string $tanggal): self
    {
        return new self($tanggal, $kelompok, null);
    }

    public static function awal(Kegiatan $kegiatan): self
    {
        return new self($kegiatan->tanggal->toDateString(), null, $kegiatan);
    }
}
