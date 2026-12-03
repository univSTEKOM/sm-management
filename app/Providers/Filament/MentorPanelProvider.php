<?php

namespace App\Providers\Filament;

use Filament\Panel;

/** Panel /mentor (role Mentor, mobile-first). Write actions always require an assignment. */
class MentorPanelProvider extends BasePanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->configure($panel, 'mentor', 'mentor')
            ->discoverResources(in: app_path('Filament/Mentor/Resources'), for: 'App\Filament\Mentor\Resources')
            ->discoverPages(in: app_path('Filament/Mentor/Pages'), for: 'App\Filament\Mentor\Pages');
    }
}
