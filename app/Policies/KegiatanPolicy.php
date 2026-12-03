<?php

namespace App\Policies;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Models\User;
use App\Support\Authorization\AccessConfig;
use App\Support\Authorization\ScopeResolver;

/** Abilities come from AccessConfig (static matrix, TD-08). Deny by default. */
class KegiatanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aktif && AccessConfig::allows('kegiatan.view', $user->role);
    }

    public function view(User $user, Kegiatan $kegiatan): bool
    {
        return ScopeResolver::allows($user, 'kegiatan.view', null, $kegiatan);
    }

    /** Report notes, meeting link and certificate details (R-01, AC-RPT-02). */
    public function viewDetail(User $user, Kegiatan $kegiatan): bool
    {
        return ScopeResolver::allows($user, 'laporan.view_detail', null, $kegiatan);
    }

    /**
     * Location and meeting links. Initial training is one shared training for every class, so anyone
     * who may see the activity may see where it takes place (owner decision 1 Dec 2026); other sessions
     * follow the detail permission (R-01).
     */
    public function viewLokasi(User $user, Kegiatan $kegiatan): bool
    {
        return $this->viewDetail($user, $kegiatan)
            || ($kegiatan->tahap === Tahap::Awal && $this->view($user, $kegiatan));
    }

    /** BR-ACT-05/11: open activities of non-archived schools only. */
    public function reschedule(User $user, Kegiatan $kegiatan): bool
    {
        return $kegiatan->status->isOpen()
            && ! $kegiatan->sekolah->isArchived()
            && ScopeResolver::allows($user, 'kegiatan.reschedule', null, $kegiatan);
    }

    /** Session name, activity type, links and notes: whoever may change the schedule. */
    public function updateDetail(User $user, Kegiatan $kegiatan): bool
    {
        return $this->reschedule($user, $kegiatan);
    }

    /** "Tunjuk Pelaksana": Superadmin and Admin Pusat only (kegiatan.assign_pelaksana). */
    public function assignPelaksana(User $user, Kegiatan $kegiatan): bool
    {
        return $kegiatan->status->isOpen()
            && ! $kegiatan->sekolah->isArchived()
            && ScopeResolver::allows($user, 'kegiatan.assign_pelaksana', null, $kegiatan);
    }

    /**
     * Mentor report (BR-ACT-04): assigned mentor only, school not archived. Initial training is
     * excluded: Admin Pusat sets its status (owner decision 30 Nov 2026).
     */
    public function report(User $user, Kegiatan $kegiatan): bool
    {
        return $kegiatan->tahap !== Tahap::Awal
            && ! $kegiatan->sekolah->isArchived()
            && ScopeResolver::allows($user, 'kegiatan.report', null, $kegiatan);
    }

    /** PD-05: Admin Pusat only, with mandatory reason enforced in the action. */
    public function adminStatus(User $user, Kegiatan $kegiatan): bool
    {
        return ! $kegiatan->sekolah->isArchived()
            && ScopeResolver::allows($user, 'kegiatan.admin_status', null, $kegiatan);
    }

    public function delete(User $user, Kegiatan $kegiatan): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
