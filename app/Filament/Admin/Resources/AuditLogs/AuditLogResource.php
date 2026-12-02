<?php

namespace App\Filament\Admin\Resources\AuditLogs;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Shared\Enums\Role;
use App\Filament\Admin\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Audit Log page (BR-AUD-03, `audit.view`, owner decision 30 Nov 2026): Superadmin only, read-only.
 * Shows who did what and when, and the before/after data when the action recorded it.
 * Registered only in the superadmin panel; AuditLogPolicy refuses everyone else as well.
 */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $slug = 'audit-log';

    protected static ?string $modelLabel = 'Audit Log';

    protected static ?string $pluralModelLabel = 'Audit Log';

    protected static string|UnitEnum|null $navigationGroup = 'Administrasi';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 30;

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')->label('Waktu')->dateTime('d M Y H:i:s')->sortable(),
                TextColumn::make('user.name')->label('Pengguna')->placeholder('Sistem')->searchable(),
                TextColumn::make('role_saat_aksi')->label('Role')->formatStateUsing(fn (?string $state) => self::roleLabel($state))->placeholder('—')->badge()->color('gray'),
                TextColumn::make('aksi')->label('Aktivitas')->searchable(),
                TextColumn::make('entitas')->label('Data')->formatStateUsing(fn (?string $state, AuditLog $record) => $state === null ? null : "{$state} #{$record->entitas_id}")->placeholder('—'),
                TextColumn::make('ip')->label('IP')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('aksi')->label('Aktivitas')->searchable()
                    ->options(fn () => AuditLog::query()->distinct()->orderBy('aksi')->pluck('aksi', 'aksi')->all()),
                SelectFilter::make('user_id')->label('Pengguna')->searchable()
                    ->options(fn () => User::query()->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('role_saat_aksi')->label('Role')
                    ->options(collect(Role::cases())->mapWithKeys(fn (Role $r) => [$r->value => $r->label()])->all()),
                SelectFilter::make('entitas')->label('Data')
                    ->options(fn () => AuditLog::query()->whereNotNull('entitas')->distinct()->orderBy('entitas')->pluck('entitas', 'entitas')->all()),
                Filter::make('rentang')->label('Tanggal')
                    ->schema([DatePicker::make('dari')->label('Dari')->native(false), DatePicker::make('sampai')->label('Sampai')->native(false)])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['dari'] ?? null, fn (Builder $q, $d) => $q->whereDate('occurred_at', '>=', $d))
                        ->when($data['sampai'] ?? null, fn (Builder $q, $d) => $q->whereDate('occurred_at', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()->label('Detail')->modalHeading('Detail Aktivitas')])
            ->toolbarActions([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(2)->schema([
                TextEntry::make('occurred_at')->label('Waktu')->dateTime('d M Y H:i:s'),
                TextEntry::make('user.name')->label('Pengguna')->placeholder('Sistem'),
                TextEntry::make('role_saat_aksi')->label('Role')->formatStateUsing(fn (?string $state) => self::roleLabel($state))->placeholder('—'),
                TextEntry::make('aksi')->label('Aktivitas'),
                TextEntry::make('entitas')->label('Data')->formatStateUsing(fn (?string $state, AuditLog $record) => $state === null ? null : "{$state} #{$record->entitas_id}")->placeholder('—'),
                TextEntry::make('ip')->label('IP')->placeholder('—'),
                TextEntry::make('user_agent')->label('Perangkat')->placeholder('—')->columnSpanFull(),
            ]),
            ViewEntry::make('perubahan')->hiddenLabel()
                ->view('filament.admin.audit-perubahan')
                ->state(fn (AuditLog $record) => self::perubahan($record))
                ->columnSpanFull(),
        ]);
    }

    /**
     * Field-by-field before/after rows; unchanged fields are left out.
     *
     * @return list<array{field: string, sebelum: string, sesudah: string}>
     */
    public static function perubahan(AuditLog $log): array
    {
        $sebelum = (array) ($log->sebelum ?? []);
        $sesudah = (array) ($log->sesudah ?? []);
        $rows = [];

        foreach (array_unique([...array_keys($sebelum), ...array_keys($sesudah)]) as $field) {
            $a = self::tampil($sebelum[$field] ?? null);
            $b = self::tampil($sesudah[$field] ?? null);

            if ($a !== $b) {
                $rows[] = ['field' => (string) $field, 'sebelum' => $a, 'sesudah' => $b];
            }
        }

        return $rows;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
        ];
    }

    private static function tampil(mixed $value): string
    {
        return match (true) {
            $value === null => '—',
            is_bool($value) => $value ? 'ya' : 'tidak',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }

    private static function roleLabel(?string $role): ?string
    {
        return $role === null ? null : (Role::tryFrom($role)?->label() ?? $role);
    }
}
