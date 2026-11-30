<?php

namespace App\Filament\Admin\Resources\ProgramMantaps\Pages;

use App\Filament\Admin\Resources\ProgramMantaps\ProgramMantapResource;
use App\Filament\Support\ProgramMantapActions;
use Filament\Resources\Pages\ListRecords;

class ListProgramMantaps extends ListRecords
{
    protected static string $resource = ProgramMantapResource::class;

    protected function getHeaderActions(): array
    {
        return [ProgramMantapActions::buat()];
    }
}
