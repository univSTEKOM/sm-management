<?php

namespace App\Policies;

use App\Domain\Audit\Models\AuditLog;
use App\Models\User;
use App\Support\Authorization\AccessConfig;

/** Audit log (BR-AUD-03, `audit.view`): Superadmin only, read-only. Nothing may change it. */
class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->aktif && AccessConfig::allows('audit.view', $user->role);
    }

    public function view(User $user, AuditLog $log): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AuditLog $log): bool
    {
        return false;
    }

    public function delete(User $user, AuditLog $log): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
