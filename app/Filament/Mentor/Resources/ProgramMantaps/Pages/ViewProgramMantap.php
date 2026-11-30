<?php

namespace App\Filament\Mentor\Resources\ProgramMantaps\Pages;

use App\Domain\Program\Models\ProgramMantap;
use App\Filament\Mentor\Resources\ProgramMantaps\ProgramMantapResource;
use App\Filament\Support\ProgramMantapActions;
use Filament\Resources\Pages\ViewRecord;

/**
 * @property ProgramMantap $record
 */
class ViewProgramMantap extends ViewRecord
{
    protected static string $resource = ProgramMantapResource::class;

    protected function getHeaderActions(): array
    {
        $segarkan = fn () => $this->record->refresh();

        return [
            ProgramMantapActions::laporKoordinasi($segarkan),
            ProgramMantapActions::catatAktivitas($segarkan),
            ProgramMantapActions::narahubung($segarkan),
        ];
    }
}
