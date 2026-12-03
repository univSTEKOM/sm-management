<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\KalenderJadwal;
use App\Filament\Admin\Resources\Jadwals\JadwalResource;
use App\Filament\Admin\Resources\Sekolahs\SekolahResource;
use App\Filament\Admin\Resources\UsulanNarahubungs\UsulanNarahubungResource;
use Filament\Panel;

/**
 * Panel /cabang (role Admin Cabang). Every query is limited to the user's own branch by
 * ScopeResolver (`cabang` scope); a record of another branch resolves to 404.
 * Program Sekolah Mantap is not registered: `program_mantap.view` is `none` for Admin Cabang.
 */
class CabangPanelProvider extends BasePanelProvider
{
    public const RESOURCES = [
        SekolahResource::class,
        JadwalResource::class,
        UsulanNarahubungResource::class,
    ];

    public const PAGES = [
        KalenderJadwal::class,
    ];

    public function panel(Panel $panel): Panel
    {
        return $this->configure($panel, 'cabang', 'admin')
            ->resources(self::RESOURCES)
            ->pages(self::PAGES);
    }
}
