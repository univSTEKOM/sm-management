<?php

namespace App\Policies;

use App\Domain\Sertifikat\Models\Sertifikat;
use App\Models\User;
use App\Support\Authorization\AccessConfig;
use App\Support\Authorization\ScopeResolver;

/**
 * Pengelolaan Sertifikat (owner decision 1 Dec 2026). Abilities come from AccessConfig (TD-08),
 * deny by default. Records are never created, edited or deleted through generic abilities:
 * every change goes through App\Domain\Sertifikat\Actions.
 */
class SertifikatPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aktif && AccessConfig::allows('sertifikat.kelola', $user->role);
    }

    public function view(User $user, Sertifikat $sertifikat): bool
    {
        return ScopeResolver::allows($user, 'sertifikat.kelola', $sertifikat->sekolah);
    }

    /** Superadmin uploads or replaces the attendance recap. */
    public function uploadRekap(User $user, Sertifikat $sertifikat): bool
    {
        return ScopeResolver::allows($user, 'sertifikat.rekap_upload', $sertifikat->sekolah);
    }

    public function downloadRekap(User $user, Sertifikat $sertifikat): bool
    {
        return ScopeResolver::allows($user, 'sertifikat.rekap_download', $sertifikat->sekolah);
    }

    /**
     * Admin Sertifikat processes certificates: since 2 Dec 2026 no manual status choice exists; this
     * ability decides whose first recap download starts the processing (UnduhRekapPresensi).
     */
    public function updateStatus(User $user, Sertifikat $sertifikat): bool
    {
        return ScopeResolver::allows($user, 'sertifikat.update_status', $sertifikat->sekolah);
    }

    /** Admin Sertifikat records, edits or replaces the SPS links. */
    public function manageLink(User $user, Sertifikat $sertifikat): bool
    {
        return ScopeResolver::allows($user, 'sertifikat.manage_link', $sertifikat->sekolah);
    }

    /** Opening an SPS link (BR-CRT-07 plus Admin Sertifikat). */
    public function openLink(User $user, Sertifikat $sertifikat): bool
    {
        return ScopeResolver::allows($user, 'sertifikat.open_link', $sertifikat->sekolah);
    }

    /** History of files, status and links, including earlier recap versions. */
    public function viewRiwayat(User $user, Sertifikat $sertifikat): bool
    {
        return ScopeResolver::allows($user, 'sertifikat.riwayat', $sertifikat->sekolah);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Sertifikat $sertifikat): bool
    {
        return false;
    }

    public function delete(User $user, Sertifikat $sertifikat): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
