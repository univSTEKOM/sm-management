<?php

namespace App\Filament\Widgets;

use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Shared\Enums\Role;
use App\Filament\Admin\Resources\ProgramMantaps\ProgramMantapResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Programme counts per stage for Superadmin and Admin Pusat in panels with the programme list; each card opens the filtered list. */
class ProgramMantapStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $heading = 'Program Sekolah Mantap';

    public static function canView(): bool
    {
        $user = auth()->user();

        // The cards link to the programme list, so the panel must register it: Superadmin also opens
        // /cabang and /mentor (panel switch), where the admin programme resource does not exist.
        return $user !== null && $user->aktif && in_array($user->role, [Role::Superadmin, Role::AdminPusat], true)
            && in_array(ProgramMantapResource::class, Filament::getCurrentPanel()?->getResources() ?? [], true);
    }

    protected function getColumns(): int
    {
        return 4;
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        /** @var User $user */
        $user = auth()->user();

        $jumlah = ProgramMantap::query()->visibleTo($user)
            ->selectRaw('status, count(*) as total')->groupBy('status')
            ->toBase()->pluck('total', 'status');

        $total = Stat::make('Total program', (int) $jumlah->sum())->url(ProgramMantapResource::getUrl('index'));

        return [$total, ...array_map(
            fn (StatusProgram $status) => Stat::make($status->label(), (int) ($jumlah[$status->value] ?? 0))
                ->color($status->color())
                ->url(ProgramMantapResource::getUrl('index', ['filters' => ['status' => ['value' => $status->value]]])),
            StatusProgram::cases(),
        )];
    }
}
