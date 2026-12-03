<?php

namespace App\Domain\Pengguna\Support;

use App\Domain\Shared\Enums\Role;
use App\Models\User;
use App\Support\Authorization\AccessConfig;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which accounts a user may manage and which roles they may hand out (`users.manage`,
 * `roles.assign`). Owner decision 30 Nov 2026: Superadmin manages every account; Admin Pusat
 * manages Admin Cabang accounts only and can never touch a Superadmin account.
 */
final class AccountScope
{
    /** May manage $target, or (without $target) open account management at all. */
    public static function manages(User $actor, ?User $target = null): bool
    {
        if (! $actor->aktif) {
            return false;
        }

        return match (AccessConfig::scope('users.manage', $actor->role)) {
            AccessConfig::ALL => true,
            AccessConfig::AKUN_CABANG => $target === null || $target->role === Role::AdminCabang,
            default => false,
        };
    }

    /** @return list<Role> */
    public static function assignableRoles(User $actor): array
    {
        if (! $actor->aktif) {
            return [];
        }

        return match (AccessConfig::scope('roles.assign', $actor->role)) {
            AccessConfig::ALL => Role::cases(),
            AccessConfig::AKUN_CABANG => [Role::AdminCabang],
            default => [],
        };
    }

    /** Limits an account list to the accounts the actor may manage. */
    public static function applyToQuery(Builder $query, User $actor): void
    {
        if (! $actor->aktif) {
            $query->whereRaw('1 = 0');

            return;
        }

        match (AccessConfig::scope('users.manage', $actor->role)) {
            AccessConfig::ALL => null,
            AccessConfig::AKUN_CABANG => $query->where($query->qualifyColumn('role'), Role::AdminCabang->value),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
