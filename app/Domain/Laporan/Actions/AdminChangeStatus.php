<?php

namespace App\Domain\Laporan\Actions;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Domain\Shared\Exceptions\DomainRuleViolation;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Admin Pusat corrects or cancels an initial training (owner decision 30 Nov 2026): its status
 * otherwise follows the schedule (PerbaruiStatusAwalOtomatis) and mentors only report Sekolah Mantap
 * sessions. Marking it done needs no note; any other status needs a reason. Same write path as a mentor report, so revision, progress, audit and event are identical.
 */
final class AdminChangeStatus
{
    public const CATATAN_SELESAI = 'Ditandai selesai oleh Admin Pusat.';

    public function __construct(private readonly ReportKegiatan $report) {}

    public function handle(User $actor, Kegiatan $kegiatan, StatusKegiatan $status, ?string $catatan = null, ?int $expectedVersion = null): Kegiatan
    {
        Gate::forUser($actor)->authorize('adminStatus', $kegiatan);

        if ($kegiatan->tahap !== Tahap::Awal) {
            throw DomainRuleViolation::withMessage('Status sesi Pelatihan Sekolah Mantap dilaporkan oleh mentor.', 'status');
        }

        $catatan = trim((string) $catatan);

        if ($catatan === '') {
            if ($status !== StatusKegiatan::Selesai) {
                throw DomainRuleViolation::withMessage('Alasan wajib diisi.', 'catatan');
            }

            $catatan = self::CATATAN_SELESAI;
        }

        return $this->report->apply($actor, $kegiatan, $status, $catatan, $expectedVersion, 'admin_pusat', $catatan);
    }
}
