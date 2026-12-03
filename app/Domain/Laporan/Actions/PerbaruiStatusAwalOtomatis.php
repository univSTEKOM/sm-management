<?php

namespace App\Domain\Laporan\Actions;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Jadwal\Models\KegiatanJadwalRiwayat;
use App\Domain\Laporan\Models\LaporanRevisi;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Support\Audit\AuditWriter;
use App\Support\Concurrency\OptimisticLock;
use App\Support\Progress\ProgressRecalculator;
use Illuminate\Support\Facades\DB;

/**
 * System update of initial trainings from their schedule (owner decision 30 Nov 2026): running
 * inside the scheduled window, done once it has ended. Run by the scheduler, so there is no actor,
 * no Gate and no report revision; the change is recorded in the audit log.
 *
 * Cancelled and finished activities are never touched. A status set by Admin Pusat stays until the
 * schedule is changed again. Sekolah Mantap sessions are left to their mentors.
 */
final class PerbaruiStatusAwalOtomatis
{
    /** @return int number of activities whose status changed */
    public function handle(): int
    {
        $ids = Kegiatan::query()
            ->where('tahap', Tahap::Awal->value)
            ->whereIn('status', [StatusKegiatan::BelumDimulai->value, StatusKegiatan::SedangBerlangsung->value])
            // A running activity may have been moved to a later date.
            ->where(fn ($q) => $q->whereDate('tanggal', '<=', today())
                ->orWhere('status', StatusKegiatan::SedangBerlangsung->value))
            ->whereHas('sekolah', fn ($q) => $q->whereNull('diarsipkan_at'))
            ->pluck('id');

        return $ids->filter(fn (int $id) => $this->perbarui($id))->count();
    }

    private function perbarui(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $sekolahId = Kegiatan::query()->whereKey($id)->value('sekolah_id');
            // Same lock order as ReportKegiatan: school first, then the activity.
            $sekolah = Sekolah::query()->whereKey($sekolahId)->lockForUpdate()->firstOrFail();

            /** @var Kegiatan $kegiatan */
            $kegiatan = Kegiatan::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($sekolah->isArchived() || ! $kegiatan->status->isOpen() || $this->ditetapkanAdmin($kegiatan)) {
                return false;
            }

            $status = $this->statusMenurutJadwal($kegiatan);

            if ($status === $kegiatan->status) {
                return false;
            }

            $sebelum = $kegiatan->status;
            $kegiatan->status = $status;
            OptimisticLock::bump($kegiatan);
            $kegiatan->save();

            ProgressRecalculator::forSekolah($sekolah);

            AuditWriter::record('kegiatan.status_otomatis', null, $kegiatan, null,
                ['status' => $sebelum->value], ['status' => $status->value]);

            return true;
        });
    }

    private function statusMenurutJadwal(Kegiatan $kegiatan): StatusKegiatan
    {
        // A 2-day training is running from the start of day 1 until the end of day 2 (2 Dec 2026).
        return match (true) {
            now()->greaterThanOrEqualTo($kegiatan->selesaiAt()) => StatusKegiatan::Selesai,
            now()->greaterThanOrEqualTo($kegiatan->mulaiAt()) => StatusKegiatan::SedangBerlangsung,
            default => StatusKegiatan::BelumDimulai,
        };
    }

    /** True when Admin Pusat set the status and the schedule has not changed since. */
    private function ditetapkanAdmin(Kegiatan $kegiatan): bool
    {
        $manual = LaporanRevisi::query()
            ->where('kegiatan_id', $kegiatan->id)
            ->where('peran_penulis', 'admin_pusat')
            ->latest('versi')
            ->first();

        return $manual !== null && ! KegiatanJadwalRiwayat::query()
            ->where('kegiatan_id', $kegiatan->id)
            ->where('created_at', '>=', $manual->created_at)
            ->exists();
    }
}
