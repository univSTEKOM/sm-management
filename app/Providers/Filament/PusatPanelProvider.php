<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\KalenderJadwal;
use App\Filament\Admin\Resources\Jadwals\JadwalResource;
use App\Filament\Admin\Resources\ProgramMantaps\ProgramMantapResource;
use App\Filament\Admin\Resources\Sekolahs\SekolahResource;
use App\Filament\Admin\Resources\Sertifikats\SertifikatResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Admin\Resources\UsulanNarahubungs\UsulanNarahubungResource;
use Filament\Panel;

/**
 * Panel /pusat (role Admin Pusat): schools, follow-up, schedules, mentor assignment,
 * programmes, certificates and progress for every branch, and Admin Cabang accounts (Pengguna
 * shows and manages only Admin Cabang accounts, see AccountScope). Default panel: unknown URLs and
 * the generic login land here, and the login then sends each account to its own panel.
 */
class PusatPanelProvider extends BasePanelProvider
{
    public const RESOURCES = [
        SekolahResource::class,
        JadwalResource::class,
        ProgramMantapResource::class,
        SertifikatResource::class,
        UsulanNarahubungResource::class,
        UserResource::class,
    ];

    public const PAGES = [
        KalenderJadwal::class,
    ];

    public function panel(Panel $panel): Panel
    {
        return $this->configure($panel, 'pusat', 'admin')
            ->default()
            ->resources(self::RESOURCES)
            ->pages(self::PAGES);
    }
}
