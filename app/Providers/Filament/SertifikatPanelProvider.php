<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Resources\Sertifikats\SertifikatResource;
use Filament\Panel;

/**
 * Panel /sertifikat (role Admin Sertifikat, owner decision 1 Dec 2026): only Pengelolaan
 * Sertifikat, shared with /superadmin and /pusat. No school dashboard, because the role reads no
 * school, schedule or statistic data; the panel opens on the certificate list.
 */
class SertifikatPanelProvider extends BasePanelProvider
{
    public const RESOURCES = [
        SertifikatResource::class,
    ];

    public function panel(Panel $panel): Panel
    {
        return $this->configure($panel, 'sertifikat', 'admin', dashboard: false)
            ->resources(self::RESOURCES);
    }
}
