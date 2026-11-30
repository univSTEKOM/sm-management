<?php

namespace App\Filament\Support;

use App\Domain\Program\Enums\StatusProgram;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sekolah\Models\Narahubung;
use App\Domain\Shared\Enums\Role;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Models\User;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** List and detail of programmes, shared by the admin and mentor panels. */
final class ProgramMantapViews
{
    public static function table(Table $table, bool $untukAdmin): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['sekolah.narahubungUtama', 'kategori', 'mentor'])
                ->withCount(['kegiatan as sesi_selesai_count' => fn (Builder $q) => $q->where('status', StatusKegiatan::Selesai->value)]))
            ->defaultSort('updated_at', 'desc')
            ->emptyStateHeading('Belum ada program')
            ->columns([
                TextColumn::make('sekolah.nama')->label('Sekolah')->searchable()->wrap(),
                TextColumn::make('kategori.nama')->label('Kelas pelatihan'),
                TextColumn::make('mentor.name')->label('Mentor')->visible($untukAdmin),
                TextColumn::make('kontak')->label('Narahubung')->placeholder('Belum diisi')
                    ->state(fn (ProgramMantap $record) => $record->kontakNama() ?? $record->kontakWa())
                    ->description(fn (ProgramMantap $record) => $record->kontakNama() === null ? null : $record->kontakWa()),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (StatusProgram $state) => $state->label())
                    ->color(fn (StatusProgram $state) => $state->color()),
                TextColumn::make('progres')->label('Progres')->placeholder('Belum dijadwalkan')
                    ->state(fn (ProgramMantap $record) => $record->progres()),
                TextColumn::make('updated_at')->label('Diperbarui')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(StatusProgram::options()),
                SelectFilter::make('mentor_id')->label('Mentor')->searchable()->visible($untukAdmin)
                    ->options(fn () => User::query()->where('role', Role::Mentor->value)->orderBy('name')->pluck('name', 'id')->all()),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Data program')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('sekolah.nama')->label('Sekolah'),
                TextEntry::make('kategori.nama')->label('Kelas pelatihan'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (StatusProgram $state) => $state->label())
                    ->color(fn (StatusProgram $state) => $state->color()),
                TextEntry::make('mentor.name')->label('Mentor yang ditugaskan'),
                TextEntry::make('kontak_nama')->label('Narahubung')->placeholder('-')
                    ->state(fn (ProgramMantap $record) => $record->kontakNama()),
                TextEntry::make('kontak_wa')->label('WhatsApp')->placeholder('-')
                    ->state(fn (ProgramMantap $record) => $record->kontakWa())
                    ->url(fn (ProgramMantap $record) => $record->kontakWa() === null ? null : Narahubung::waLink($record->kontakWa()), shouldOpenInNewTab: true),
                TextEntry::make('progres')->label('Progres')->placeholder('Belum dijadwalkan')
                    ->state(fn (ProgramMantap $record) => $record->progres()),
            ]),
            Section::make('Hasil koordinasi mentor')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('bersedia')->label('Kesediaan')->placeholder('Belum dilaporkan')
                    ->state(fn (ProgramMantap $record) => match ($record->bersedia) {
                        true => 'Bersedia',
                        false => 'Belum bersedia',
                        null => null,
                    }),
                TextEntry::make('jadwal_diinginkan')->label('Pilihan hari dan tanggal')->placeholder('-'),
                TextEntry::make('waktu_diinginkan')->label('Waktu pelaksanaan')->placeholder('-'),
                TextEntry::make('jumlah_sesi_diusulkan')->label('Jumlah sesi diusulkan')->placeholder('-'),
                TextEntry::make('kebutuhan_teknis')->label('Kebutuhan teknis')->placeholder('-'),
                TextEntry::make('dikoordinasikan_at')->label('Dilaporkan pada')->dateTime('d M Y H:i')->placeholder('-'),
            ]),
            Section::make('Sesi resmi')->columnSpanFull()->schema([
                ViewEntry::make('sesi')->hiddenLabel()->view('filament.program.sesi'),
            ]),
            Section::make('Riwayat progres')->columnSpanFull()->schema([
                ViewEntry::make('riwayat')->hiddenLabel()->view('filament.program.riwayat'),
            ]),
        ]);
    }
}
