<?php

namespace App\Filament\Admin\Resources\ProgramMantaps\Pages;

use App\Domain\Program\Models\ProgramMantap;
use App\Filament\Admin\Resources\ProgramMantaps\ProgramMantapResource;
use App\Filament\Admin\Resources\Sekolahs\SekolahResource;
use App\Filament\Support\ProgramMantapActions;
use App\Filament\Support\ProgramMantapDetailActions;
use App\Filament\Support\ProgramMantapViews;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * @property ProgramMantap $record
 */
class ViewProgramMantap extends ViewRecord
{
    // Contact, coordination result and activities sit in their own sections (owner decision
    // 2 Dec 2026); among admin roles only Superadmin may run the mentor steps (full access).
    use ProgramMantapDetailActions;

    protected static string $resource = ProgramMantapResource::class;

    public function getTitle(): string|Htmlable
    {
        return ProgramMantapViews::judul($this->record);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return ProgramMantapViews::subjudul($this->record);
    }

    protected function getHeaderActions(): array
    {
        $segarkan = fn () => $this->record->refresh();

        return [
            ProgramMantapActions::tetapkanJadwal($segarkan),
            ProgramMantapActions::ubah($segarkan),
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
