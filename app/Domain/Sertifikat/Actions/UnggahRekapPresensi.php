<?php

namespace App\Domain\Sertifikat\Actions;

use App\Domain\Sertifikat\Enums\AksiRiwayatSertifikat;
use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use App\Domain\Sertifikat\Events\RekapPresensiDiunggah;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Sertifikat\Models\SertifikatRekap;
use App\Domain\Sertifikat\Support\RiwayatSertifikat;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Superadmin hands the attendance recap of one certificate unit to Admin Sertifikat (owner
 * decision 1 Dec 2026), replacing WhatsApp. Every upload is a new version; a replaced file stays
 * on the private disk for audit. The first upload moves "Menunggu Rekap Presensi" to "Rekap
 * Presensi Tersedia". A replacement keeps the current stage and the work history: once processing
 * started it is recorded as a document change to review (owner decision 2 Dec 2026); the new
 * version counts as reviewed when Admin Sertifikat downloads it (Sertifikat::rekapPerluDitinjau).
 */
final class UnggahRekapPresensi
{
    public function handle(User $actor, Sertifikat $sertifikat, string $path, string $namaAsli, ?int $ukuran = null): SertifikatRekap
    {
        Gate::forUser($actor)->authorize('uploadRekap', $sertifikat);

        $data = Validator::make(
            ['path' => trim($path), 'nama_asli' => trim($namaAsli)],
            [
                'path' => ['required', 'string', 'max:2000'],
                'nama_asli' => ['required', 'string', 'max:255'],
            ],
            ['required' => ':attribute wajib diisi.'],
            ['path' => 'File rekap presensi', 'nama_asli' => 'Nama file rekap presensi'],
        )->validate();

        $this->pastikanFileSah($data['path'], $data['nama_asli']);

        [$rekap, $pengganti] = DB::transaction(function () use ($actor, $sertifikat, $data, $ukuran) {
            /** @var Sertifikat $locked */
            $locked = Sertifikat::query()->whereKey($sertifikat->getKey())->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('uploadRekap', $locked);

            /** @var SertifikatRekap|null $sebelumnya */
            $sebelumnya = $locked->rekap()->first();
            $statusSebelum = $locked->status_proses;

            $rekap = SertifikatRekap::create([
                'sertifikat_id' => $locked->id,
                'versi' => ($sebelumnya->versi ?? 0) + 1,
                'path' => $data['path'],
                'nama_asli' => $data['nama_asli'],
                'ukuran' => $ukuran,
                'diunggah_oleh' => $actor->id,
            ]);

            if ($statusSebelum === StatusProsesSertifikat::MenungguRekap) {
                $locked->status_proses = StatusProsesSertifikat::RekapTersedia;
            }

            $locked->version++;
            $locked->save();

            $sudahDiproses = in_array($statusSebelum, [StatusProsesSertifikat::Diproses, StatusProsesSertifikat::Tersedia], true);

            RiwayatSertifikat::catat(
                $locked,
                $actor,
                $sebelumnya === null ? AksiRiwayatSertifikat::RekapUnggah : AksiRiwayatSertifikat::RekapGanti,
                $sebelumnya?->nama_asli,
                $rekap->nama_asli.' (versi '.$rekap->versi.')',
                catatan: $sebelumnya !== null && $sudahDiproses
                    ? 'Diganti setelah proses sertifikat dimulai; perlu ditinjau Admin Sertifikat.'
                    : null,
            );

            if ($statusSebelum !== $locked->status_proses) {
                RiwayatSertifikat::catat($locked, $actor, AksiRiwayatSertifikat::Status, $statusSebelum->value, $locked->status_proses->value,
                    catatan: 'Otomatis: rekap presensi diunggah.');
            }

            AuditWriter::record(
                $sebelumnya === null ? 'sertifikat.rekap_unggah' : 'sertifikat.rekap_ganti',
                $actor,
                $locked,
                null,
                ['rekap_versi' => $sebelumnya?->versi, 'rekap_file' => $sebelumnya?->nama_asli, 'status_proses' => $statusSebelum->value],
                ['rekap_versi' => $rekap->versi, 'rekap_file' => $rekap->nama_asli, 'status_proses' => $locked->status_proses->value],
            );

            return [$rekap, $sebelumnya !== null];
        });

        DB::afterCommit(fn () => RekapPresensiDiunggah::dispatch($sertifikat->id, $actor->id, $pengganti));

        return $rekap;
    }

    /** Only PDF, XLS, XLSX and CSV files stored by the upload form in the private recap folder. */
    private function pastikanFileSah(string $path, string $namaAsli): void
    {
        $ekstensiAsli = Str::lower(pathinfo($namaAsli, PATHINFO_EXTENSION));
        $ekstensiFile = Str::lower(pathinfo($path, PATHINFO_EXTENSION));

        if (! in_array($ekstensiAsli, SertifikatRekap::EKSTENSI, true) || ! in_array($ekstensiFile, SertifikatRekap::EKSTENSI, true)) {
            throw DomainRuleViolation::withMessage('Format file rekap presensi harus PDF, XLS, XLSX, atau CSV.', 'path');
        }

        if (! Str::startsWith($path, SertifikatRekap::DIREKTORI.'/') || Str::contains($path, '..')) {
            throw DomainRuleViolation::withMessage('Lokasi file rekap presensi tidak sah.', 'path');
        }

        if (! Storage::disk(SertifikatRekap::DISK)->exists($path)) {
            throw DomainRuleViolation::withMessage('File rekap presensi tidak ditemukan. Unggah ulang file tersebut.', 'path');
        }
    }
}
