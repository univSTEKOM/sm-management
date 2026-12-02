<?php

namespace App\Filament\Support;

use Filament\Actions\Action;

/**
 * Programme detail actions that live inside their own section (owner decision 2 Dec 2026), not side
 * by side in the page header. Defined as page actions (`{name}Action()`), so they keep the page
 * record, the policies and the usual action API, and the sections render them with
 * `filament.program.aksi`.
 */
trait ProgramMantapDetailActions
{
    public function laporKoordinasiAction(): Action
    {
        return ProgramMantapActions::laporKoordinasi();
    }

    public function catatAktivitasAction(): Action
    {
        return ProgramMantapActions::catatAktivitas();
    }

    public function perbaruiNarahubungAction(): Action
    {
        return ProgramMantapActions::narahubung();
    }
}
