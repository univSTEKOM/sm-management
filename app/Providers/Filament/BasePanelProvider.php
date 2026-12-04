<?php

namespace App\Providers\Filament;

use App\Domain\Master\Models\AppSetting;
use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Livewire\DatabaseNotifications;
use App\Filament\Pages\DashboardSekolahMitra;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Http\Middleware\SinkronkanStatusPelatihanAwal;
use App\Models\User;
use App\Support\Theme\BrandPalette;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Saade\FilamentFullCalendar\FilamentFullCalendarPlugin;

/**
 * Shared configuration of every panel (TD-12 revisi 30 Nov 2026: one panel per role).
 *
 * All panels use the same login, guard, `users` table, middleware and idle timeout. A panel
 * only chooses its id, path, theme and the resources/pages it registers; data access is
 * still decided by Policy + ScopeResolver, never by panel membership alone.
 */
abstract class BasePanelProvider extends PanelProvider
{
    protected function configure(Panel $panel, string $id, string $theme, bool $dashboard = true): Panel
    {
        return $panel
            ->id($id)
            ->path($id)
            ->viteTheme("resources/css/filament/{$theme}/theme.css")
            // Bump ?v= whenever the icon file changes: browsers cache favicons by URL for a long time.
            ->favicon(asset('favicon.png?v=2'))
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            // Calendar (TD-13): standard MIT views only. `interaction` and every premium plugin stay unregistered.
            ->plugin(FilamentFullCalendarPlugin::make()->plugins(['dayGrid', 'timeGrid', 'list'], false)->locale('id'))
            ->globalSearch(false)
            // Bell with the unread count (per-user notifications.read_at), plus "Tandai dibaca" per item.
            ->databaseNotifications(livewireComponent: DatabaseNotifications::class)
            ->databaseNotificationsPolling('60s')
            ->colors([
                'primary' => BrandPalette::primary(),
                'gray' => BrandPalette::gray(),
            ])
            // The certificate panel has no school dashboard: its role reads no school data.
            ->pages($dashboard ? [DashboardSekolahMitra::class] : [])
            ->navigationItems(self::linkNavigationItems())
            ->userMenuItems(self::panelSwitchItems($id))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // Persistent: also applied to Livewire update requests of this panel.
            ->authMiddleware([
                EnforceIdleTimeout::class,
                // Fallback when the scheduler is not running: initial training status follows its schedule.
                SinkronkanStatusPelatihanAwal::class,
            ], isPersistent: true);
    }

    /** Panel labels shown in the user menu switch, in menu order. */
    public const PANEL_LABELS = [
        'superadmin' => 'Panel Superadmin',
        'pusat' => 'Panel Admin Pusat',
        'cabang' => 'Panel Admin Cabang',
        'mentor' => 'Panel Mentor',
        'sertifikat' => 'Panel Admin Sertifikat',
    ];

    /** Icon per panel in the user menu switch. */
    private const PANEL_ICONS = [
        'superadmin' => Heroicon::OutlinedShieldCheck,
        'pusat' => Heroicon::OutlinedBuildingOffice2,
        'cabang' => Heroicon::OutlinedMapPin,
        'mentor' => Heroicon::OutlinedAcademicCap,
        'sertifikat' => Heroicon::OutlinedDocumentCheck,
    ];

    /**
     * "Ganti panel" entries in the user (profile) menu: one per other panel the signed-in user may
     * open. Only Superadmin can open more than one panel, so other roles see no entry. The target
     * panel still authorizes every request.
     *
     * @return array<int, Action>
     */
    private static function panelSwitchItems(string $current): array
    {
        $items = [];
        $sort = 0;

        foreach (self::PANEL_LABELS as $id => $label) {
            $sort++;

            if ($id === $current) {
                continue;
            }

            $items[] = Action::make("panel-{$id}")
                ->label($label)
                ->icon(self::PANEL_ICONS[$id])
                ->sort($sort)
                ->url(fn () => Filament::getPanel($id)->getUrl())
                ->visible(function () use ($id): bool {
                    $user = auth()->user();
                    $panel = Filament::getPanel($id);

                    return $user instanceof User && $panel !== null && $user->canAccessPanel($panel);
                });
        }

        return $items;
    }

    /**
     * Links are read when the navigation is rendered, never while the panel is registered:
     * booting must work on a database that has not been migrated yet.
     *
     * @return array<int, NavigationItem>
     */
    private static function linkNavigationItems(): array
    {
        $links = [
            [AppSetting::LINK_REGISTRASI, 'Registrasi', Heroicon::OutlinedClipboardDocumentList],
            [AppSetting::LINK_PRESENSI, 'Presensi', Heroicon::OutlinedCheckCircle],
            [AppSetting::LINK_ZOOM, 'Zoom', Heroicon::OutlinedVideoCamera],
        ];

        return array_map(fn (array $link, int $i) => NavigationItem::make($link[1])
            ->icon($link[2])
            ->group('Tautan')
            ->sort(($i + 1) * 10)
            ->visible(fn () => filled(AppSetting::get($link[0])))
            ->url(fn () => AppSetting::get($link[0]), shouldOpenInNewTab: true), $links, array_keys($links));
    }
}
