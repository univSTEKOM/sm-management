<?php

namespace App\Support\Navigation;

use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Per-user "not yet reviewed" badges on sidebar menus. Separate from the notification bell: a
 * notification is read through its own `read_at`; a menu is reviewed by opening it. Neither touches
 * the other.
 *
 * Activities are records created after the user last opened the menu, counted on the same scoped
 * query the menu lists (so only records the user may see). Two small queries per badged menu (the
 * review moment and the count) on a full page load; the sidebar is not re-rendered on Livewire requests.
 */
final class AktivitasMenu
{
    /**
     * Badge text for a menu, null when nothing is new (hidden badge).
     *
     * @param  Closure(CarbonInterface): Builder<covariant Model>  $baru  scoped query of the activities created after the given moment
     */
    public static function badge(MenuAktivitas $menu, Closure $baru): ?string
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return null;
        }

        $jumlah = $baru(self::batas($user, $menu))->count();

        return $jumlah > 0 ? (string) $jumlah : null;
    }

    /** Last time the user opened the menu; a user who never did starts from account creation. */
    public static function batas(User $user, MenuAktivitas $menu): CarbonInterface
    {
        $ditinjau = MenuTinjauan::query()->where('user_id', $user->id)->where('menu', $menu->value)->value('ditinjau_at');

        return $ditinjau !== null ? Carbon::parse($ditinjau) : ($user->created_at ?? now());
    }

    /** Opening the menu reviews everything created until now. Activities created later stay counted. */
    public static function tandaiDitinjau(MenuAktivitas $menu, ?User $user = null): void
    {
        $user ??= auth()->user();

        if (! $user instanceof User) {
            return;
        }

        $now = now();

        MenuTinjauan::query()->upsert(
            [['user_id' => $user->id, 'menu' => $menu->value, 'ditinjau_at' => $now, 'created_at' => $now, 'updated_at' => $now]],
            ['user_id', 'menu'],
            ['ditinjau_at', 'updated_at'],
        );
    }
}
