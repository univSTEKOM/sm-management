<?php

namespace App\Domain\Sekolah\Support;

use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Models\User;
use App\Support\Authorization\AccessConfig;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

/**
 * Klasemen kategori pelatihan (PRD 13.8, FR-RNK-01, BR-RNK-01..04): how many distinct partner
 * schools take each training class, all of Central Java, for every role (`klasemen.view` is ALL).
 * Source (owner decision 2 Dec 2026): Program Sekolah Mantap classes whose schedule is set.
 *
 *  - one school counts once per class, however many sessions or programmes it has (BR-RNK-01/02);
 *  - only official partners count, i.e. `tanggal_mitra` is set: initial training Selesai or a
 *    Pelatihan Sekolah Mantap session scheduled (BR-RNK-04, BR-SCH-02 revised 4 Dec 2026);
 *  - archived partners still count (BR-RNK-04);
 *  - categories without schools are listed with 0 (AC-RNK-05);
 *  - descending by count, equal counts share a rank (dense ranking, AC-RNK-03).
 */
final class KlasemenKategori
{
    /** Programmes whose official schedule is set (owner decision 2 Dec 2026). */
    public const STATUS_TERHITUNG = [StatusProgram::Terjadwal, StatusProgram::Berlangsung, StatusProgram::Selesai];

    public static function bolehMelihat(User $user): bool
    {
        return $user->aktif && AccessConfig::allows('klasemen.view', $user->role);
    }

    /** @return Collection<int, array{id: int, nama: string, jumlah: int, peringkat: int}> */
    public static function handle(User $actor): Collection
    {
        if (! self::bolehMelihat($actor)) {
            throw new AuthorizationException('Tidak berwenang melihat klasemen.');
        }

        // Owner decision 2 Dec 2026: counted from Program Sekolah Mantap classes whose schedule is set
        // (Terjadwal, Berlangsung, Selesai), not from the categories on the school record. Unique
        // schools per class (BR-RNK-01/02), official partners only, archived ones included (BR-RNK-04).
        $jumlah = ProgramMantap::query()
            ->whereIn('program_mantap.status', array_map(fn (StatusProgram $s) => $s->value, self::STATUS_TERHITUNG))
            ->whereHas('sekolah', fn ($q) => $q->whereNotNull('tanggal_mitra'))
            ->groupBy('kategori_id')
            ->selectRaw('kategori_id, count(distinct sekolah_id) as jumlah')
            ->toBase()
            ->pluck('jumlah', 'kategori_id')
            ->map(fn ($n) => (int) $n);

        $rows = KategoriPelatihan::query()
            // An inactive class stays in the ranking while schools still count in it.
            ->where(fn ($q) => $q->where('aktif', true)->orWhereIn('id', $jumlah->keys()->all()))
            ->get()
            ->each(fn (KategoriPelatihan $k) => $k->setAttribute('jumlah', $jumlah->get($k->id, 0)))
            ->sortBy([['jumlah', 'desc'], ['nama', 'asc']])
            ->values();

        $hasil = collect();
        $peringkat = 0;
        $sebelumnya = null;

        foreach ($rows as $kategori) {
            $jumlah = (int) $kategori->getAttribute('jumlah');

            if ($jumlah !== $sebelumnya) {
                $peringkat++;
                $sebelumnya = $jumlah;
            }

            $hasil->push(['id' => $kategori->id, 'nama' => $kategori->nama, 'jumlah' => $jumlah, 'peringkat' => $peringkat]);
        }

        return $hasil;
    }
}
