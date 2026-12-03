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

    public static function judul(ProgramMantap $program): string
    {
        return $program->sekolah->nama;
    }

    public static function subjudul(ProgramMantap $program): string
    {
        return "{$program->kategori->nama} · {$program->status->label()}";
    }

    /**
     * Programme detail (owner decision 2 Dec 2026): information, school contact, then "Laporan dan
     * Aktivitas" with the coordination result (the conclusion) and the activity history (the track
     * record) as two separate parts. Each action sits in its own section; the page supplies them
     * through ProgramMantapDetailActions.
     */
    public static function infolist(Schema $schema): Schema
    {
        $aksi = fn (string $key, array $names) => ViewEntry::make($key)->hiddenLabel()->columnSpanFull()
            ->view('filament.program.aksi', ['aksi' => $names]);

        return $schema->components([
            Section::make('Informasi Program')->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->columnSpanFull()->schema([
                TextEntry::make('sekolah.nama')->label('Sekolah'),
                TextEntry::make('kategori.nama')->label('Kelas pelatihan'),
                TextEntry::make('mentor.name')->label('Mentor yang ditugaskan'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (StatusProgram $state) => $state->label())
                    ->color(fn (StatusProgram $state) => $state->color()),
                TextEntry::make('progres')->label('Progres')->placeholder('Belum dijadwalkan')
                    ->state(fn (ProgramMantap $record) => $record->progres()),
            ]),
            Section::make('Narahubung Sekolah')->columns(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                TextEntry::make('kontak_nama')->label('Nama')->placeholder('-')
                    ->state(fn (ProgramMantap $record) => $record->kontakNama()),
                TextEntry::make('kontak_wa')->label('WhatsApp')->placeholder('-')
                    ->state(fn (ProgramMantap $record) => $record->kontakWa())
                    ->url(fn (ProgramMantap $record) => $record->kontakWa() === null ? null : Narahubung::waLink($record->kontakWa()), shouldOpenInNewTab: true),
                $aksi('aksi_narahubung', ['perbaruiNarahubung']),
            ]),
            Section::make('Laporan dan Aktivitas')->columnSpanFull()
                ->description('Hasil Koordinasi adalah kesimpulan koordinasi dengan sekolah. Riwayat Aktivitas adalah rekam jejak komunikasi dan pekerjaan mentor.')
                ->columns(['default' => 1, 'lg' => 2])
                ->schema([
                    Section::make('Hasil Koordinasi')->compact()->schema([
                        ViewEntry::make('hasil_koordinasi_view')->hiddenLabel()->view('filament.program.hasil-koordinasi'),
                        $aksi('aksi_koordinasi', ['laporKoordinasi']),
                    ]),
                    Section::make('Riwayat Aktivitas')->compact()->schema([
                        $aksi('aksi_aktivitas', ['catatAktivitas']),
                        ViewEntry::make('aktivitas_view')->hiddenLabel()->view('filament.program.aktivitas'),
                    ]),
                ]),
            Section::make('Sesi resmi')->columnSpanFull()->schema([
                ViewEntry::make('sesi')->hiddenLabel()->view('filament.program.sesi'),
            ]),
            Section::make('Riwayat program')->description('Semua perubahan program dan sesi, termasuk yang dicatat sistem.')
                ->columnSpanFull()->collapsible()->collapsed()->schema([
                    ViewEntry::make('riwayat')->hiddenLabel()->view('filament.program.riwayat'),
                ]),
        ]);
    }
}
