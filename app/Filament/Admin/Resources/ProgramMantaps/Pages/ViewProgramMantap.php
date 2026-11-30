<?php

namespace App\Filament\Admin\Resources\ProgramMantaps\Pages;

use App\Domain\Program\Models\ProgramMantap;
use App\Filament\Admin\Resources\ProgramMantaps\ProgramMantapResource;
use App\Filament\Admin\Resources\Sekolahs\SekolahResource;
use App\Filament\Support\ProgramMantapActions;
use Filament\Actions\Action;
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
            ProgramMantapActions::tetapkanJadwal($segarkan),
            ProgramMantapActions::ubah($segarkan),
            ProgramMantapActions::narahubung($segarkan),
            // Existing sessions are rescheduled from the school page.
            Action::make('halamanSekolah')
                ->label('Kelola Sesi di Halaman Sekolah')
                ->icon('heroicon-o-building-library')
                ->color('gray')
                ->visible(fn () => $this->record->jumlah_sesi !== null)
                ->url(fn () => SekolahResource::getUrl('view', ['record' => $this->record->sekolah_id])),
        ];
    }
}
