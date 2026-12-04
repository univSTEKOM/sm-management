<?php

namespace App\Filament\Mentor\Resources\Sekolahs\Pages;

use App\Filament\Mentor\Resources\Sekolahs\SekolahResource;
use App\Support\Navigation\AktivitasMenu;
use App\Support\Navigation\MenuAktivitas;
use Filament\Resources\Pages\ListRecords;

class ListSekolahs extends ListRecords
{
    protected static string $resource = SekolahResource::class;

    public function mount(): void
    {
        parent::mount();

        AktivitasMenu::tandaiDitinjau(MenuAktivitas::SekolahMentor);
    }
}
