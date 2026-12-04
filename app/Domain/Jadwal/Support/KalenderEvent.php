<?php

namespace App\Domain\Jadwal\Support;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Support\Theme\BrandPalette;

/**
 * Maps a kegiatan to a FullCalendar event object. Colour encodes the stage (Awal red,
 * Tindak Lanjut blue); the status is always spelled out as a label, and a cancelled
 * activity stays on the calendar with a distinct marker (class `kal-batal`).
 */
final class KalenderEvent
{
    public const WARNA_AWAL = BrandPalette::TAHAP_AWAL;

    public const WARNA_TL = BrandPalette::TAHAP_TINDAK_LANJUT;

    public const WARNA_BATAL = BrandPalette::DIBATALKAN;

    /**
     * School-name row colour of a Pelatihan Mantap card, per training category (PRD section 3 names).
     * Dark, mutually distinct hues: white text stays readable on each, and each stands out from the
     * blue card and from the red Pelatihan Awal card.
     */
    public const WARNA_KATEGORI = [
        'Jasa Layanan Bisnis' => '#0F766E',                        // teal
        'Konten Kreator, Live Sales, Musik AI + DJ' => '#BE185D',  // pink
        'Akuntan Bisnis dan Perpajakan' => '#B45309',              // amber
        'Pengacara Bisnis' => '#334155',                           // slate
        'Arsitek Kontraktor Sipil' => '#4D7C0F',                   // olive green
        'Barbershop' => '#6D28D9',                                 // violet
    ];

    /** Categories added later still get a stable colour, picked by id from the same set. */
    public static function warnaKategori(?int $id, ?string $nama): ?string
    {
        if ($id === null) {
            return null;
        }

        $palet = array_values(self::WARNA_KATEGORI);

        return self::WARNA_KATEGORI[(string) $nama] ?? $palet[$id % count($palet)];
    }

    /**
     * Every calendar entry of an activity: a 2-day initial training shows on both days (the second
     * entry id is "{id}-hari2"; the detail modal reads the activity id before the dash).
     *
     * @return list<array<string, mixed>>
     */
    public static function semua(Kegiatan $kegiatan): array
    {
        $events = [self::from($kegiatan)];

        if ($kegiatan->tanggal_hari2 !== null) {
            $tanggal = $kegiatan->tanggal_hari2->toDateString();
            $events[] = [
                'id' => $kegiatan->id.'-hari2',
                'start' => $tanggal.'T'.substr((string) $kegiatan->waktu_mulai_hari2, 0, 8),
                'end' => $tanggal.'T'.substr((string) $kegiatan->waktu_selesai_hari2, 0, 8),
                'extendedProps' => ['sesi' => $kegiatan->labelSesi().' (hari ke-2)'] + $events[0]['extendedProps'],
            ] + $events[0];
        }

        return $events;
    }

    /** @return array<string, mixed> */
    public static function from(Kegiatan $kegiatan): array
    {
        $tanggal = $kegiatan->tanggal->toDateString();
        $batal = $kegiatan->status === StatusKegiatan::Dibatalkan;
        $warna = $batal ? self::WARNA_BATAL : ($kegiatan->tahap === Tahap::Awal ? self::WARNA_AWAL : self::WARNA_TL);
        $kategori = $kegiatan->tahap === Tahap::TindakLanjut && $kegiatan->program_id !== null ? $kegiatan->program?->kategori : null;

        return [
            'id' => (string) $kegiatan->id,
            'title' => $kegiatan->sekolah->nama,
            'start' => $tanggal.'T'.substr((string) $kegiatan->waktu_mulai, 0, 8),
            'end' => $tanggal.'T'.substr((string) $kegiatan->waktu_selesai, 0, 8),
            'backgroundColor' => $warna,
            'borderColor' => $warna,
            'classNames' => $batal ? ['kal-'.$kegiatan->tahap->value, 'kal-batal'] : ['kal-'.$kegiatan->tahap->value],
            'extendedProps' => [
                'tahap' => $kegiatan->tahap->label(),
                'tahapKey' => $kegiatan->tahap->value,
                // Pelatihan Mantap only: the category colours the school-name row of the card.
                'kategori' => $kategori?->nama,
                'warnaKategori' => self::warnaKategori($kategori?->id, $kategori?->nama),
                'sesi' => $kegiatan->labelSesi(),
                'mentor' => $kegiatan->mentorPelaksana?->name,
                'status' => $kegiatan->status->label(),
                'statusKey' => $kegiatan->status->value,
            ],
        ];
    }
}
