<?php

namespace App\Http\Controllers;

use App\Domain\Sertifikat\Actions\UnduhRekapPresensi;
use App\Domain\Sertifikat\Models\SertifikatRekap;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Attendance recap files live on the private disk and are only served here (owner decision
 * 1 Dec 2026). The current version: Superadmin, Admin Pusat and Admin Sertifikat
 * (`sertifikat.rekap_download`). An earlier, replaced version is audit material and also needs
 * `sertifikat.riwayat` (Superadmin, Admin Sertifikat).
 *
 * Owner decision 2 Dec 2026: the download is recorded, and the first download by Admin Sertifikat
 * starts the processing (UnduhRekapPresensi). That happens only after authorization passed and the
 * file was found, so a refused or failed download changes nothing.
 */
class RekapPresensiDownloadController extends Controller
{
    public function download(SertifikatRekap $rekap, UnduhRekapPresensi $unduh): StreamedResponse
    {
        $sertifikat = $rekap->sertifikat;

        Gate::authorize('downloadRekap', $sertifikat);

        if (! $rekap->isTerkini()) {
            Gate::authorize('viewRiwayat', $sertifikat);
        }

        $disk = Storage::disk(SertifikatRekap::DISK);

        abort_unless($disk->exists($rekap->path), 404);

        $response = $disk->download($rekap->path, $rekap->nama_asli);

        $unduh->handle(request()->user(), $rekap);

        return $response;
    }
}
