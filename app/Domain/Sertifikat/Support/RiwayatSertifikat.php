<?php

namespace App\Domain\Sertifikat\Support;

use App\Domain\Sertifikat\Enums\AksiRiwayatSertifikat;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Sertifikat\Models\SertifikatRiwayat;
use App\Models\User;

/** Writes the append-only certificate history. Call inside the action's transaction. */
final class RiwayatSertifikat
{
    public static function catat(
        Sertifikat $sertifikat,
        User $actor,
        AksiRiwayatSertifikat $aksi,
        ?string $sebelum = null,
        ?string $sesudah = null,
        ?string $catatan = null,
    ): SertifikatRiwayat {
        return SertifikatRiwayat::create([
            'sertifikat_id' => $sertifikat->id,
            'aksi' => $aksi,
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
            'catatan' => filled($catatan) ? trim((string) $catatan) : null,
            'oleh' => $actor->id,
        ]);
    }
}
