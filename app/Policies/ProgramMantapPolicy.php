<?php

namespace App\Policies;

use App\Domain\Program\Models\ProgramMantap;
use App\Models\User;
use App\Support\Authorization\AccessConfig;
use App\Support\Authorization\ScopeResolver;

/**
 * Admin Pusat (and Superadmin) manage every programme; a mentor works only on programmes assigned
 * to them. Writes are refused for archived schools. Deny by default.
 */
class ProgramMantapPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aktif && AccessConfig::allows('program_mantap.view', $user->role);
    }

    public function view(User $user, ProgramMantap $program): bool
    {
        return ScopeResolver::allowsProgram($user, 'program_mantap.view', $program);
    }

    /** Class and mentor. */
    public function manage(User $user, ProgramMantap $program): bool
    {
        return ! $program->sekolah->isArchived() && ScopeResolver::allowsProgram($user, 'program_mantap.manage', $program);
    }

    /** Set or extend the official schedule, only after the school confirmed. */
    public function jadwalkan(User $user, ProgramMantap $program): bool
    {
        return $program->status->dapatDijadwalkan() && $this->manage($user, $program);
    }

    public function updateKontak(User $user, ProgramMantap $program): bool
    {
        return $this->manage($user, $program) || $this->catatAktivitas($user, $program);
    }

    public function laporkanKoordinasi(User $user, ProgramMantap $program): bool
    {
        return $program->status->menerimaLaporanKoordinasi() && $program->jumlah_sesi === null
            && $this->catatAktivitas($user, $program);
    }

    public function catatAktivitas(User $user, ProgramMantap $program): bool
    {
        return ! $program->sekolah->isArchived() && ScopeResolver::allowsProgram($user, 'program_mantap.coordinate', $program);
    }

    /** Programmes are created only through BuatProgramMantap (SekolahPolicy::createProgram). */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ProgramMantap $program): bool
    {
        return false;
    }

    public function delete(User $user, ProgramMantap $program): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
