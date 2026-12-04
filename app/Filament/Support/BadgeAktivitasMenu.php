<?php

namespace App\Filament\Support;

use App\Support\Navigation\AktivitasMenu;
use App\Support\Navigation\MenuAktivitas;
use Carbon\CarbonInterface;
use Filament\Navigation\NavigationItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Per-user "not yet reviewed" badge for a resource or page menu (AktivitasMenu).
 *
 * Filament builds navigation items while the panel is served, before the page mounts. The badge is
 * therefore a closure evaluated when the sidebar renders, so opening the menu (which reviews it in
 * mount()) already hides the badge on that same page.
 */
trait BadgeAktivitasMenu
{
    abstract protected static function menuAktivitas(): MenuAktivitas;

    /** @return Builder<covariant Model> activities the user may see, created after $sejak */
    abstract protected static function aktivitasBaru(CarbonInterface $sejak): Builder;

    public static function badgeAktivitas(): ?string
    {
        return AktivitasMenu::badge(static::menuAktivitas(), fn (CarbonInterface $sejak) => static::aktivitasBaru($sejak));
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return static::menuAktivitas()->tooltip();
    }

    /** @return array<NavigationItem> */
    public static function getNavigationItems(): array
    {
        return array_map(
            fn (NavigationItem $item) => $item->badge(fn (): ?string => static::badgeAktivitas()),
            parent::getNavigationItems(),
        );
    }
}
