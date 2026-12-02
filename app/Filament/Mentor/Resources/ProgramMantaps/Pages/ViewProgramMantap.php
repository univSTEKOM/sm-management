<?php

namespace App\Filament\Mentor\Resources\ProgramMantaps\Pages;

use App\Domain\Program\Models\ProgramMantap;
use App\Filament\Mentor\Resources\ProgramMantaps\ProgramMantapResource;
use App\Filament\Support\ProgramMantapDetailActions;
use App\Filament\Support\ProgramMantapViews;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * @property ProgramMantap $record
 */
class ViewProgramMantap extends ViewRecord
{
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

    /** Coordination, activity and contact actions sit in their own sections. */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
