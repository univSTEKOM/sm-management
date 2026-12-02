<?php

namespace App\Policies;

use App\Domain\Pengguna\Support\AccountScope;
use App\Models\User;

/**
 * Account management (BR-USR-01, AC-USR-01; owner decision 30 Nov 2026): Superadmin manages
 * every account, Admin Pusat only Admin Cabang accounts (see AccountScope). Accounts are never
 * deleted (FR-USR-02). A Superadmin cannot deactivate, reset or change the role of
 * their own account, so the system is never locked out by accident (assumption F2-A03).
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return AccountScope::manages($user);
    }

    public function view(User $user, User $target): bool
    {
        return AccountScope::manages($user, $target);
    }

    public function create(User $user): bool
    {
        return AccountScope::manages($user) && AccountScope::assignableRoles($user) !== [];
    }

    public function update(User $user, User $target): bool
    {
        return AccountScope::manages($user, $target);
    }

    public function assignRole(User $user, User $target): bool
    {
        return AccountScope::manages($user, $target) && AccountScope::assignableRoles($user) !== [] && ! $user->is($target);
    }

    public function deactivate(User $user, User $target): bool
    {
        return AccountScope::manages($user, $target) && ! $user->is($target) && $target->aktif;
    }

    public function activate(User $user, User $target): bool
    {
        return AccountScope::manages($user, $target) && ! $target->aktif;
    }

    public function resetPassword(User $user, User $target): bool
    {
        return AccountScope::manages($user, $target) && ! $user->is($target);
    }

    public function delete(User $user, User $target): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $target): bool
    {
        return false;
    }

    public function restore(User $user, User $target): bool
    {
        return false;
    }
}
