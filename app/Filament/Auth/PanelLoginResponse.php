<?php

namespace App\Filament\Auth;

use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * After login: a user who may open the panel of this login page stays there (intended URL
 * honoured); otherwise they land on the dashboard of their own panel (TD-12 revisi).
 */
class PanelLoginResponse implements LoginResponse
{
    public function toResponse($request): RedirectResponse|Redirector
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User || $user->homePanelId() === null || $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            return redirect()->intended(Filament::getUrl());
        }

        $home = $user->homePanelId();

        // The session helper, not \$request->session(): Livewire requests may carry no session.
        session()->forget('url.intended');

        return redirect()->to(Filament::getPanel($home)->getUrl());
    }
}
