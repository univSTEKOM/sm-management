<?php

namespace App\Domain\Program\Support;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Program\Models\ProgramMantapLog;
use App\Domain\Sertifikat\Support\SertifikatRegistry;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Models\User;

/** Status and log of a programme. Call inside the transaction of the change that caused it. */
final class ProgramProgress
{
    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function catat(
        ProgramMantap $program,
        User $actor,
        AktivitasProgram $aktivitas,
        ?StatusProgram $sebelum,
        ?string $catatan = null,
        ?string $tanggal = null,
        ?Kegiatan $kegiatan = null,
        ?array $data = null,
    ): ProgramMantapLog {
        return ProgramMantapLog::create([
            'program_id' => $program->id,
            'aktivitas' => $aktivitas,
            'tanggal_aktivitas' => $tanggal ?? today()->toDateString(),
            'status_sebelum' => $sebelum,
            'status_sesudah' => $program->status,
            'kegiatan_id' => $kegiatan?->id,
            'catatan' => filled($catatan) ? trim((string) $catatan) : null,
            'data' => $data,
            'oleh' => $actor->id,
        ]);
    }

    /**
     * Derives the status of a scheduled programme from its sessions. It is finished only when the
     * planned number of sessions is done and none is still open. Does nothing before scheduling.
     */
    public static function hitungStatus(ProgramMantap $program): void
    {
        if ($program->jumlah_sesi === null) {
            return;
        }

        $sesi = $program->kegiatan()->where('status', '<>', StatusKegiatan::Dibatalkan->value)->get();
        $selesai = $sesi->where('status', StatusKegiatan::Selesai)->count();

        $sebelum = $program->status;
        $program->status = match (true) {
            $sesi->isEmpty() => StatusProgram::MenungguPenjadwalan,
            $selesai === $sesi->count() && $selesai >= $program->jumlah_sesi => StatusProgram::Selesai,
            $selesai > 0 || $sesi->contains('status', StatusKegiatan::SedangBerlangsung) => StatusProgram::Berlangsung,
            default => StatusProgram::Terjadwal,
        };

        // Reopening a finished programme must not give the school two running ones of the same class.
        if ($sebelum === StatusProgram::Selesai && $program->status !== StatusProgram::Selesai) {
            ProgramRules::pastikanKelasBelumBerjalan($program->sekolah_id, $program->kategori_id, $program->id);
        }

        $program->save();

        // Owner decision 1 Dec 2026: a finished programme gets one certificate record.
        if ($program->status === StatusProgram::Selesai) {
            SertifikatRegistry::untukProgram($program);
        }
    }

    /** A report on one session of a programme (from either mentor report path). */
    public static function dariLaporanSesi(Kegiatan $kegiatan, User $actor, string $catatan, ?string $tanggal = null): void
    {
        if ($kegiatan->program_id === null) {
            return;
        }

        /** @var ProgramMantap $program */
        $program = ProgramMantap::query()->whereKey($kegiatan->program_id)->lockForUpdate()->firstOrFail();
        $sebelum = $program->status;

        self::hitungStatus($program);

        $aktivitas = match ($kegiatan->status) {
            StatusKegiatan::Selesai => AktivitasProgram::SesiSelesai,
            StatusKegiatan::SedangBerlangsung => AktivitasProgram::SesiBerlangsung,
            StatusKegiatan::Dibatalkan => AktivitasProgram::SesiDibatalkan,
            StatusKegiatan::BelumDimulai => AktivitasProgram::SesiBelumDimulai,
        };

        self::catat($program, $actor, $aktivitas, $sebelum, $catatan, $tanggal, $kegiatan,
            ['sesi' => $kegiatan->nama_sesi, 'status_sesi' => $kegiatan->status->value]);

        if ($program->status === StatusProgram::Selesai && $sebelum !== StatusProgram::Selesai) {
            self::catat($program, $actor, AktivitasProgram::SeluruhSesiSelesai, $sebelum, tanggal: $tanggal);
        }
    }
}
