<?php

namespace App\Filament\Admin\Resources\Sertifikats\Pages;

use App\Filament\Admin\Resources\Sertifikats\SertifikatResource;
use App\Filament\Admin\Resources\Sertifikats\Widgets\SertifikatStats;
use Filament\Resources\Pages\ListRecords;

class ListSertifikats extends ListRecords
{
    protected static string $resource = SertifikatResource::class;

    public function getSubheading(): ?string
    {
        return 'Rekap presensi, proses, dan link SPS sertifikat Pelatihan Awal dan Program Sekolah Mantap yang sudah selesai.';
    }

    protected function getHeaderWidgets(): array
    {
        return [SertifikatStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
