<?php

namespace App\Support\Progress;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Rangkaian\Models\RangkaianTlRiwayat;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Shared\Enums\PosisiTahap;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Recomputes the derived state of one school (PRD 15.3–15.5, BR-TL-06/12,
 * FR-CRT-01). Call it inside the same transaction as the change that caused it.
 * Cancelled activities never count as active or pending.
 */
final class ProgressRecalculator
{
    public static function forSekolah(Sekolah $sekolah): ProgressResult
    {
        /** @var Collection<int, Kegiatan> $kegiatan */
        $kegiatan = $sekolah->kegiatan()->lockForUpdate()->get();

        $awalSelesai = $kegiatan->first(fn (Kegiatan $k) => $k->tahap === Tahap::Awal && $k->status === StatusKegiatan::Selesai);
        $tl = $kegiatan->filter(fn (Kegiatan $k) => $k->tahap === Tahap::TindakLanjut);

        $sesiTerakhirDibatalkan = self::releaseCancelledLastSession($sekolah, $tl);

        $tlAktif = $tl->filter(fn (Kegiatan $k) => $k->status !== StatusKegiatan::Dibatalkan);

        // A school can take several classes (owner clarification 2 Dec 2026). Each Program Sekolah
        // Mantap has its own status, progress and certificate (ProgramProgress); the former series
        // ("sesi terakhir", tl_selesai_at, series certificate) only covers sessions without a programme.
        $seriAktif = $tlAktif->filter(fn (Kegiatan $k) => $k->program_id === null);
        $sesiTerakhir = $seriAktif->first(fn (Kegiatan $k) => $k->is_sesi_terakhir);

        $rangkaianSelesai = $sesiTerakhir !== null
            && $seriAktif->every(fn (Kegiatan $k) => $k->status === StatusKegiatan::Selesai);

        // The school summary never overrides a class: it stays "Tindak Lanjut" while any programme
        // session is still open.
        $programTerbuka = $tlAktif->contains(fn (Kegiatan $k) => $k->program_id !== null && $k->status->isOpen());

        // BR-TL-05 (revised 4 Dec 2026): the initial training is optional, so a school that went
        // straight to Pelatihan Sekolah Mantap follows its sessions. Calon Mitra only means neither
        // a finished initial training nor any non-cancelled session yet.
        $posisi = match (true) {
            $awalSelesai === null && $tlAktif->isEmpty() => PosisiTahap::CalonMitra,
            $tlAktif->isEmpty() => PosisiTahap::MitraBelumTl,
            $rangkaianSelesai && ! $programTerbuka => PosisiTahap::SelesaiProgram,
            default => PosisiTahap::MitraTl,
        };

        // Owner decision 4 Dec 2026 (BR-SCH-02 revised): a school becomes a partner either when its
        // initial training is Selesai (on that training's date) or, when it only takes Pelatihan
        // Sekolah Mantap, when its first session is scheduled (on the day it was scheduled). With
        // both, the earlier date counts.
        $tanggalMitra = collect([
            Carbon::make($awalSelesai?->tanggal),
            Carbon::make($tlAktif->sortBy('created_at')->first()?->created_at)?->startOfDay(),
        ])->filter()->min();

        $wasMitra = $sekolah->tanggal_mitra !== null;
        $wasSelesai = $sekolah->tl_selesai_at !== null;

        $sekolah->posisi_tahap = $posisi;
        $sekolah->tanggal_mitra = $tanggalMitra;
        $sekolah->tl_selesai_at = $rangkaianSelesai ? ($sekolah->tl_selesai_at ?? now()) : null;
        $sekolah->saveQuietly();

        if ($awalSelesai !== null) {
            $awal = Sertifikat::firstOrCreate(
                ['sekolah_id' => $sekolah->id, 'tahap' => Tahap::Awal->value],
                ['kegiatan_acuan_id' => $awalSelesai->id],
            );

            // The record follows the schedule that is finished now (e.g. a new initial training
            // finished after the earlier one was reverted or cancelled).
            if ((int) $awal->kegiatan_acuan_id !== (int) $awalSelesai->id) {
                $awal->update(['kegiatan_acuan_id' => $awalSelesai->id]);
            }
        }

        if ($rangkaianSelesai) {
            // The series record has no programme; programme records are made by SertifikatRegistry.
            $sertifikat = Sertifikat::firstOrCreate(
                ['sekolah_id' => $sekolah->id, 'tahap' => Tahap::TindakLanjut->value, 'program_id' => null],
                ['kegiatan_acuan_id' => $sesiTerakhir->id],
            );

            if ((int) $sertifikat->kegiatan_acuan_id !== (int) $sesiTerakhir->id) {
                $sertifikat->update(['kegiatan_acuan_id' => $sesiTerakhir->id]);
            }

            if (! $wasSelesai) {
                RangkaianTlRiwayat::create([
                    'sekolah_id' => $sekolah->id,
                    'aksi' => 'selesai_otomatis',
                    'kegiatan_id' => $sesiTerakhir->id,
                ]);
            }
        }

        return new ProgressResult(
            menjadiMitra: ! $wasMitra && $tanggalMitra !== null,
            rangkaianSelesai: ! $wasSelesai && $rangkaianSelesai,
            sesiTerakhirDibatalkan: $sesiTerakhirDibatalkan,
        );
    }

    /** BR-TL-12 / FR-JTL-10: a cancelled last session no longer counts as the last session. */
    private static function releaseCancelledLastSession(Sekolah $sekolah, Collection $tl): bool
    {
        $cancelled = $tl->first(fn (Kegiatan $k) => $k->program_id === null && $k->is_sesi_terakhir && $k->status === StatusKegiatan::Dibatalkan);

        if ($cancelled === null) {
            return false;
        }

        $cancelled->is_sesi_terakhir = false;
        $cancelled->saveQuietly();

        RangkaianTlRiwayat::create([
            'sekolah_id' => $sekolah->id,
            'aksi' => 'sesi_terakhir_dibatalkan',
            'kegiatan_id' => $cancelled->id,
        ]);

        return true;
    }
}
