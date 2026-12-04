<?php

namespace App\Filament\Mentor\Resources\ProgramMantaps;

use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Shared\Enums\Role;
use App\Filament\Mentor\Resources\ProgramMantaps\Pages\ListProgramMantaps;
use App\Filament\Mentor\Resources\ProgramMantaps\Pages\ViewProgramMantap;
use App\Filament\Support\BadgeAktivitasMenu;
use App\Filament\Support\ProgramMantapActions;
use App\Filament\Support\ProgramMantapViews;
use App\Support\Authorization\ScopeResolver;
use App\Support\Navigation\MenuAktivitas;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Programmes assigned to the signed-in mentor (anything else is a 404). */
class ProgramMantapResource extends Resource
{
    protected static ?string $model = ProgramMantap::class;

    protected static ?string $slug = 'program-saya';

    protected static ?string $modelLabel = 'Program';

    protected static ?string $pluralModelLabel = 'Program Sekolah Mantap';

    protected static ?string $navigationLabel = 'Program Saya';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?int $navigationSort = 1;

    protected static bool $isGloballySearchable = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // Superadmin (full access) may open the mentor panel's read pages; data and actions follow the policies.
        return $user !== null && $user->aktif && in_array($user->role, [Role::Mentor, Role::Superadmin], true);
    }

    use BadgeAktivitasMenu;

    protected static function menuAktivitas(): MenuAktivitas
    {
        return MenuAktivitas::ProgramSaya;
    }

    /** Programmes assigned to the mentor. */
    protected static function aktivitasBaru(CarbonInterface $sejak): Builder
    {
        return static::getEloquentQuery()->where('program_mantap.created_at', '>', $sejak);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->tap(fn (Builder $query) => ScopeResolver::applyToProgramQuery($query, auth()->user(), 'program_mantap.view'));
    }

    public static function table(Table $table): Table
    {
        return ProgramMantapViews::table($table, untukAdmin: false)
            ->recordActions([ViewAction::make()->label('Buka'), ProgramMantapActions::catatAktivitas()]);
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
