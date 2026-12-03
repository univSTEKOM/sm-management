<?php

namespace App\Http\Controllers;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Entry points outside the panels (TD-12 revisi, 30 Nov 2026):
 *  - `/` and `/login` send a signed-in user to the panel of their role, a guest to the login page;
 *  - `/admin/...` (the former shared admin panel) keeps old bookmarks working by moving the
 *    same path to the user's own panel. The target panel still authorizes every request.
 */
class PanelRedirectController
{
    public function home(Request $request): RedirectResponse
    {
        $panel = $this->homePanel($request);

        return redirect()->to($panel?->getUrl() ?? Filament::getDefaultPanel()->getLoginUrl());
    }

    public function legacyAdmin(Request $request, string $path = ''): RedirectResponse
    {
        $panel = $this->homePanel($request) ?? Filament::getDefaultPanel();
        $query = $request->getQueryString();

        return redirect()->to(url($panel->getPath().($path === '' ? '' : '/'.$path)).($query ? '?'.$query : ''));
    }

    private function homePanel(Request $request): ?Panel
    {
        $user = $request->user();
        $id = $user instanceof User ? $user->homePanelId() : null;

        return $id === null ? null : Filament::getPanel($id);
    }
}
