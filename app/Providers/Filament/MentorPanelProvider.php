<?php

namespace App\Providers\Filament;

use App\Domain\Master\Models\AppSetting;
use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Pages\DashboardSekolahMitra;
use App\Http\Middleware\EnforceIdleTimeout;
use App\Support\Theme\BrandPalette;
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

class MentorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('mentor')
            ->path('mentor')
            ->viteTheme('resources/css/filament/mentor/theme.css')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            // Calendar (TD-13): standard MIT views only. `interaction` and every premium plugin stay unregistered.
            ->plugin(FilamentFullCalendarPlugin::make()->plugins(['dayGrid', 'timeGrid', 'list'], false)->locale('id'))
            ->globalSearch(false)
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->colors([
                'primary' => BrandPalette::primary(),
                'gray' => BrandPalette::gray(),
            ])
            ->discoverResources(in: app_path('Filament/Mentor/Resources'), for: 'App\Filament\Mentor\Resources')
            ->discoverPages(in: app_path('Filament/Mentor/Pages'), for: 'App\Filament\Mentor\Pages')
            ->pages([
                DashboardSekolahMitra::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Mentor/Widgets'), for: 'App\Filament\Mentor\Widgets')
            ->widgets([
            ])
            ->navigationItems(self::linkNavigationItems())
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
            ], isPersistent: true);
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
