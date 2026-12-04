<?php

namespace App\Filament\Mentor\Resources\ProgramMantaps\Pages;

use App\Filament\Mentor\Resources\ProgramMantaps\ProgramMantapResource;
use App\Support\Navigation\AktivitasMenu;
use App\Support\Navigation\MenuAktivitas;
use Filament\Resources\Pages\ListRecords;

class ListProgramMantaps extends ListRecords
{
    protected static string $resource = ProgramMantapResource::class;

    public function mount(): void
    {
        parent::mount();

        AktivitasMenu::tandaiDitinjau(MenuAktivitas::ProgramSaya);
    }
}
