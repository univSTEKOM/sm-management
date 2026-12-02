<?php

namespace App\Filament\Admin\Resources\Sertifikats\Pages;

use App\Domain\Sertifikat\Models\Sertifikat;
use App\Filament\Admin\Resources\Sertifikats\SertifikatResource;
use App\Filament\Support\SertifikatActions;
use Filament\Resources\Pages\ViewRecord;

/**
 * Detail of one certificate unit. Actions sit in the page header; there is no edit page: data comes from the schedule and changes only through domain actions.
 *
 * @property Sertifikat $record
 */
class ViewSertifikat extends ViewRecord
{
    protected static string $resource = SertifikatResource::class;

    public function getTitle(): string
    {
        return 'Sertifikat '.$this->record->sekolah->nama;
    }

    /** The certificate status is the first thing to read (not the training's own status). */
    public function getSubheading(): ?string
    {
        return $this->record->kelasLabel().' · Status sertifikat: '.$this->record->status_proses->label();
    }

    /** Each action is shown only to the role allowed to run it (SertifikatPolicy). */
    protected function getHeaderActions(): array
    {
        return [
            SertifikatActions::unggahRekap(),
            SertifikatActions::unduhRekap(),
            SertifikatActions::simpanLink(),
        ];
    }
}
