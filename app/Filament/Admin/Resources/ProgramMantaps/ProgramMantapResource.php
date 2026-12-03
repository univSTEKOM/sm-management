<?php

namespace App\Filament\Admin\Resources\ProgramMantaps;

use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Filament\Admin\Resources\ProgramMantaps\Pages\ListProgramMantaps;
use App\Filament\Admin\Resources\ProgramMantaps\Pages\ViewProgramMantap;
use App\Filament\Support\ProgramMantapActions;
use App\Filament\Support\ProgramMantapViews;
use App\Support\Authorization\ScopeResolver;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** All Sekolah Mantap programmes (Superadmin, Admin Pusat). Writes go through domain actions only. */
class ProgramMantapResource extends Resource
{
    protected static ?string $model = ProgramMantap::class;

    protected static ?string $slug = 'program-sekolah-mantap';

    protected static ?string $modelLabel = 'Program Sekolah Mantap';

    protected static ?string $pluralModelLabel = 'Program Sekolah Mantap';

    protected static string|UnitEnum|null $navigationGroup = 'Jadwal';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static bool $isGloballySearchable = false;

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->where('status', StatusProgram::MenungguPenjadwalan->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Program menunggu penjadwalan';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->tap(fn (Builder $query) => ScopeResolver::applyToProgramQuery($query, auth()->user(), 'program_mantap.view'));
    }

    public static function table(Table $table): Table
    {
        return ProgramMantapViews::table($table, untukAdmin: true)
            ->recordActions([ViewAction::make()->label('Detail'), ProgramMantapActions::tetapkanJadwal()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ProgramMantapViews::infolist($schema);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProgramMantaps::route('/'),
            'view' => ViewProgramMantap::route('/{record}'),
        ];
    }
}
