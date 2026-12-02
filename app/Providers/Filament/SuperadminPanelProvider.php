<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\KalenderJadwal;
use App\Filament\Admin\Pages\PengaturanAplikasi;
use App\Filament\Admin\Resources\AuditLogs\AuditLogResource;
use App\Filament\Admin\Resources\Jadwals\JadwalResource;
use App\Filament\Admin\Resources\Master\Cabangs\CabangResource;
use App\Filament\Admin\Resources\Master\JenisKegiatans\JenisKegiatanResource;
use App\Filament\Admin\Resources\Master\KabupatenKotas\KabupatenKotaResource;
use App\Filament\Admin\Resources\Master\KategoriPelatihans\KategoriPelatihanResource;
use App\Filament\Admin\Resources\Master\MetodeKegiatans\MetodeKegiatanResource;
use App\Filament\Admin\Resources\ProgramMantaps\ProgramMantapResource;
use App\Filament\Admin\Resources\Sekolahs\SekolahResource;
use App\Filament\Admin\Resources\Sertifikats\SertifikatResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Admin\Resources\UsulanNarahubungs\UsulanNarahubungResource;
use Filament\Panel;

/**
 * Panel /superadmin (role Superadmin, full access: owner decision 30 Nov 2026). Master data,
 * application settings and the audit log live only here; school, schedule, programme and
 * account pages are shared with the other admin panels.
 */
class SuperadminPanelProvider extends BasePanelProvider
{
    public const RESOURCES = [
        SekolahResource::class,
        JadwalResource::class,
        ProgramMantapResource::class,
        SertifikatResource::class,
        UsulanNarahubungResource::class,
        UserResource::class,
        AuditLogResource::class,
        CabangResource::class,
        KabupatenKotaResource::class,
        KategoriPelatihanResource::class,
        JenisKegiatanResource::class,
        MetodeKegiatanResource::class,
    ];

    public const PAGES = [
        KalenderJadwal::class,
        PengaturanAplikasi::class,
    ];

    public function panel(Panel $panel): Panel
    {
        return $this->configure($panel, 'superadmin', 'admin')
            ->resources(self::RESOURCES)
            ->pages(self::PAGES);
    }
}
