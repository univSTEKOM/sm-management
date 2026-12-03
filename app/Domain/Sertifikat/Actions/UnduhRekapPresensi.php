<?php

namespace App\Domain\Sertifikat\Actions;

use App\Domain\Sertifikat\Enums\AksiRiwayatSertifikat;
use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use App\Domain\Sertifikat\Events\StatusSertifikatDiubah;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Sertifikat\Models\SertifikatRekap;
use App\Domain\Sertifikat\Support\RiwayatSertifikat;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Records one download of an attendance recap (owner decision 2 Dec 2026). Called by the download
 * endpoint after authorization and after the file was found, right before the file is sent.
 *
 *  - Every download is written to the history (who, when, which version), whatever the role.
 *  - The first download of the current recap by a user allowed to process certificates
 *    (`sertifikat.update_status`: Admin Sertifikat) moves "Rekap Presensi Tersedia" to "Sertifikat
 *    Sedang Diproses". The row lock makes this happen once, even for parallel downloads.
 *  - Downloads by Superadmin or Admin Pusat, repeated downloads and downloads of an older version
 *    never change the status.
 */
final class UnduhRekapPresensi
{
    public function handle(User $actor, SertifikatRekap $rekap): Sertifikat
    {
        Gate::forUser($actor)->authorize('downloadRekap', $rekap->sertifikat);

        [$sertifikat, $mulaiProses] = DB::transaction(function () use ($actor, $rekap) {
            /** @var Sertifikat $locked */
            $locked = Sertifikat::query()->whereKey($rekap->sertifikat_id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('downloadRekap', $locked);

            $terkini = (int) $locked->rekap()->value('id') === (int) $rekap->id;
            $sebelum = $locked->status_proses;
            $mulaiProses = $terkini
                && $sebelum === StatusProsesSertifikat::RekapTersedia
                && Gate::forUser($actor)->allows('updateStatus', $locked);

            RiwayatSertifikat::catat($locked, $actor, AksiRiwayatSertifikat::RekapUnduh,
                sesudah: "{$rekap->nama_asli} (versi {$rekap->versi})",
                catatan: $terkini ? null : 'Versi lama (sudah diganti).');

            if ($mulaiProses) {
                $locked->status_proses = StatusProsesSertifikat::Diproses;
                $locked->version++;
                $locked->save();

                RiwayatSertifikat::catat($locked, $actor, AksiRiwayatSertifikat::Status, $sebelum->value, $locked->status_proses->value,
                    catatan: 'Otomatis: rekap presensi pertama kali diunduh Admin Sertifikat.');
            }

            AuditWriter::record('sertifikat.rekap_unduh', $actor, $locked, null,
                ['status_proses' => $sebelum->value],
                ['rekap_versi' => $rekap->versi, 'rekap_file' => $rekap->nama_asli, 'status_proses' => $locked->status_proses->value]);

            return [$locked, $mulaiProses];
        });

        if ($mulaiProses) {
            DB::afterCommit(fn () => StatusSertifikatDiubah::dispatch($sertifikat->id, $actor->id, StatusProsesSertifikat::Diproses));
        }

        return $sertifikat;
    }
}
