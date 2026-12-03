<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\CabangPanelProvider;
use App\Providers\Filament\MentorPanelProvider;
use App\Providers\Filament\PusatPanelProvider;
use App\Providers\Filament\SertifikatPanelProvider;
use App\Providers\Filament\SuperadminPanelProvider;

return [
    AppServiceProvider::class,
    SuperadminPanelProvider::class,
    PusatPanelProvider::class,
    CabangPanelProvider::class,
    MentorPanelProvider::class,
    SertifikatPanelProvider::class,
];
