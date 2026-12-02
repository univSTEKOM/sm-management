<?php

namespace App\Domain\Sertifikat\Support;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;

/**
 * Creates the certificate record of a finished Program Sekolah Mantap (owner decision 1 Dec 2026):
 * one record per programme, never per session. The reference schedule is the last non-cancelled
 * session (latest date, then latest end time). Call inside the transaction that finished it.
 */
final class SertifikatRegistry
{
    public static function untukProgram(ProgramMantap $program): ?Sertifikat
    {
        if ($program->status !== StatusProgram::Selesai) {
            return null;
        }

        $acuan = self::sesiTerakhir($program);

        if ($acuan === null) {
            return null;
        }

        /** @var Sertifikat|null $sertifikat */
        $sertifikat = Sertifikat::query()->where('program_id', $program->id)->lockForUpdate()->first();

        if ($sertifikat === null) {
            return Sertifikat::create([
                'sekolah_id' => $program->sekolah_id,
                'tahap' => Tahap::TindakLanjut->value,
                'program_id' => $program->id,
                'kegiatan_acuan_id' => $acuan->id,
            ]);
        }

        // A programme reopened and finished again refers to its new last session.
        if ((int) $sertifikat->kegiatan_acuan_id !== (int) $acuan->id) {
            $sertifikat->update(['kegiatan_acuan_id' => $acuan->id]);
        }

        return $sertifikat;
    }

    public static function sesiTerakhir(ProgramMantap $program): ?Kegiatan
    {
        /** @var Kegiatan|null */
        return $program->kegiatan()
            ->reorder()
            ->where('status', '<>', StatusKegiatan::Dibatalkan->value)
            ->orderByDesc('tanggal')
            ->orderByDesc('waktu_selesai')
            ->orderByDesc('id')
            ->first();
    }
}
