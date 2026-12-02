<?php

namespace App\Filament\Admin\Resources\Sertifikats;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Shared\Enums\Tahap;
use App\Filament\Admin\Resources\Sertifikats\Pages\ListSertifikats;
use App\Filament\Admin\Resources\Sertifikats\Pages\ViewSertifikat;
use App\Filament\Admin\Resources\Sertifikats\Widgets\SertifikatStats;
use App\Filament\Support\SertifikatActions;
use App\Models\User;
use App\Support\Authorization\AccessConfig;
use App\Support\Authorization\ScopeResolver;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Pengelolaan Sertifikat (owner decision 1 Dec 2026): attendance recap hand-over from Superadmin to
 * Admin Sertifikat, processing status and SPS links per certificate unit. Every row refers to the
 * existing schedule and programme data; nothing is copied or edited here. Registered in the
 * /superadmin, /pusat and /sertifikat panels; SertifikatPolicy decides every action.
 */
class SertifikatResource extends Resource
{
    protected static ?string $model = Sertifikat::class;

    protected static ?string $slug = 'pengelolaan-sertifikat';

    protected static ?string $modelLabel = 'Sertifikat';

    protected static ?string $pluralModelLabel = 'Pengelolaan Sertifikat';

    protected static ?string $navigationLabel = 'Pengelolaan Sertifikat';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static ?int $navigationSort = 5;

    protected static bool $isGloballySearchable = false;

    public static function getNavigationBadge(): ?string
    {
        $status = self::memprosesSertifikat() ? StatusProsesSertifikat::RekapTersedia : StatusProsesSertifikat::MenungguRekap;

        $count = static::getEloquentQuery()->where('status_proses', $status->value)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return self::memprosesSertifikat()
            ? 'Rekap presensi tersedia, belum diunduh'
            : 'Menunggu rekap presensi';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['sekolah.cabang', 'program.kategori', 'program.mentor', 'kegiatanAcuan.mentorPelaksana', 'rekapTerkini.pengunggah'])
            ->tap(fn (Builder $query) => ScopeResolver::applyToSertifikatQuery($query, auth()->user(), 'sertifikat.kelola'))
            ->tap(fn (Builder $query) => Sertifikat::batasiPelatihanSelesai($query));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc(self::tanggalSubquery())->orderByDesc('sertifikat.id'))
            ->emptyStateHeading('Belum ada pelatihan selesai')
            ->emptyStateDescription('Pelatihan Awal dan Program Sekolah Mantap muncul di sini setelah selesai dilaksanakan.')
            ->columns([
                TextColumn::make('nomor')->label('No.')->rowIndex(),
                TextColumn::make('sekolah.nama')->label('Nama Sekolah')->searchable()->wrap()
                    ->description(fn (Sertifikat $record) => $record->sekolah->cabang?->getAttribute('nama')),
                TextColumn::make('kelas')->label('Kelas Pelatihan')->wrap()
                    ->state(fn (Sertifikat $record) => $record->kelasLabel()),
                TextColumn::make('kegiatanAcuan.tanggal')->label('Tanggal Pelaksanaan')->date('d M Y')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(self::tanggalSubquery(), $direction)),
                TextColumn::make('mentor')->label('Mentor')->wrap()->visibleFrom('md')
                    ->state(fn (Sertifikat $record) => $record->mentorLabel()),
                TextColumn::make('status_rekap')->label('Status Rekap Presensi')->badge()
                    ->state(fn (Sertifikat $record) => match (true) {
                        $record->rekapTerkini === null => 'Belum diunggah',
                        $record->rekapPerluDitinjau() => 'Diganti, perlu ditinjau',
                        default => 'Tersedia',
                    })
                    ->description(fn (Sertifikat $record) => $record->rekapTerkini === null ? null : 'Versi '.$record->rekapTerkini->versi)
                    ->color(fn (Sertifikat $record) => match (true) {
                        $record->rekapTerkini === null => 'gray',
                        $record->rekapPerluDitinjau() => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('status_proses')->label('Status Sertifikat')->badge()
                    ->formatStateUsing(fn (StatusProsesSertifikat $state) => $state->label())
                    ->color(fn (StatusProsesSertifikat $state) => $state->color()),
            ])
            ->filters([
                SelectFilter::make('kelas')->label('Kelas Pelatihan')
                    ->options(fn () => ['awal' => 'Pelatihan Awal', 'rangkaian' => 'Rangkaian tindak lanjut (tanpa kelas)']
                        + KategoriPelatihan::query()->orderBy('nama')->pluck('nama', 'id')->mapWithKeys(fn ($nama, $id) => ["k{$id}" => $nama])->all())
                    ->query(fn (Builder $query, array $data) => match (true) {
                        blank($data['value'] ?? null) => $query,
                        $data['value'] === 'awal' => $query->where('tahap', Tahap::Awal->value),
                        $data['value'] === 'rangkaian' => $query->where('tahap', Tahap::TindakLanjut->value)->whereNull('program_id'),
                        default => $query->whereHas('program', fn (Builder $q) => $q->where('kategori_id', (int) substr((string) $data['value'], 1))),
                    }),
                SelectFilter::make('status_rekap')->label('Status Rekap Presensi')
                    ->options(['tersedia' => 'Tersedia', 'belum' => 'Belum diunggah'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'tersedia' => $query->whereHas('rekap'),
                        'belum' => $query->whereDoesntHave('rekap'),
                        default => $query,
                    }),
                SelectFilter::make('status_proses')->label('Status Sertifikat')
                    ->options(StatusProsesSertifikat::options()),
            ])
            ->recordActions([
                ViewAction::make()->label('Detail'),
                SertifikatActions::unduhRekap(),
            ])
            ->toolbarActions([]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Pelatihan')
                ->description('Diambil dari jadwal pelatihan dan program yang sudah ada; ubah di menu Jadwal atau Program.')
                ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->columnSpanFull()
                ->schema([
                    TextEntry::make('status_sertifikat')->label('Status sertifikat')->badge()
                        ->state(fn (Sertifikat $record) => $record->status_proses->label())
                        ->color(fn (Sertifikat $record) => $record->status_proses->color()),
                    TextEntry::make('sekolah.nama')->label('Nama sekolah'),
                    TextEntry::make('sekolah.cabang.nama')->label('Cabang')->placeholder('-'),
                    TextEntry::make('kelas')->label('Kelas pelatihan')->state(fn (Sertifikat $record) => $record->kelasLabel()),
                    TextEntry::make('kegiatanAcuan.tanggal')->label('Tanggal pelaksanaan')->date('l, d M Y')
                        ->helperText(fn (Sertifikat $record) => $record->program_id !== null ? 'Sesi terakhir program' : null),
                    TextEntry::make('mentor')->label('Mentor')->state(fn (Sertifikat $record) => $record->mentorLabel()),
                    TextEntry::make('jenis')->label('Sertifikat diterbitkan')
                        ->state(fn (Sertifikat $record) => $record->jenisDiterbitkan()),
                    ViewEntry::make('jadwal')->label('Jadwal pelaksanaan pelatihan')->columnSpanFull()->view('filament.sertifikat.jadwal'),
                ]),
            Section::make('Rekap Presensi')
                ->description('Diunggah Superadmin setelah pelatihan selesai. Format: PDF, XLS, XLSX, CSV.')
                ->columnSpanFull()
                ->schema([
                    Grid::make(['default' => 1, 'sm' => 3])->schema([
                        TextEntry::make('rekapTerkini.nama_asli')->label('File terkini')->placeholder('Belum diunggah')
                            ->state(fn (Sertifikat $record) => $record->rekapTerkini === null ? null : "{$record->rekapTerkini->nama_asli} (versi {$record->rekapTerkini->versi})")
                            ->badge(fn (Sertifikat $record) => $record->rekapPerluDitinjau())
                            ->color(fn (Sertifikat $record) => $record->rekapPerluDitinjau() ? 'warning' : null)
                            ->helperText(fn (Sertifikat $record) => $record->rekapPerluDitinjau()
                                ? 'File diganti setelah proses dimulai; perlu ditinjau Admin Sertifikat.'
                                : null),
                        TextEntry::make('rekapTerkini.pengunggah.name')->label('Diunggah oleh')->placeholder('-'),
                        TextEntry::make('rekapTerkini.created_at')->label('Waktu unggah')->dateTime('d M Y H:i')->placeholder('-'),
                        TextEntry::make('diunduh_oleh')->label('Pertama diunduh Admin Sertifikat')->placeholder('Belum diunduh')
                            ->state(fn (Sertifikat $record) => $record->unduhanPertamaAdminSertifikat()?->pengguna?->name),
                        TextEntry::make('diunduh_at')->label('Waktu unduh pertama')->placeholder('-')
                            ->state(fn (Sertifikat $record) => $record->unduhanPertamaAdminSertifikat()?->created_at->translatedFormat('d M Y H:i')),
                    ]),
                    ViewEntry::make('versi_rekap')->label('Riwayat file rekap')->view('filament.sertifikat.rekap-versi')
                        ->visible(fn (Sertifikat $record) => Gate::allows('viewRiwayat', $record) && $record->rekap()->count() > 1),
                ]),
            Section::make('Proses Sertifikat')
                ->description('Status berubah otomatis mengikuti aktivitas unggah rekap, unduh rekap, dan input link SPS.')
                ->columnSpanFull()
                ->schema([
                    ViewEntry::make('tahapan')->hiddenLabel()->view('filament.sertifikat.tahapan'),
                    TextEntry::make('tanggal_terbit')->label('Tanggal terbit')->date('d M Y')->placeholder('-'),
                ]),
            Section::make('Link Sertifikat SPS')
                ->description('Tautan SPS berisi kumpulan sertifikat peserta, diinput Admin Sertifikat.')
                ->columnSpanFull()
                ->schema([self::linkEntries()]),
            Section::make('Riwayat Aktivitas')
                ->description('Kronologis: unggah dan penggantian rekap, setiap unduhan rekap, perubahan status, serta input dan penggantian link SPS.')
                ->columnSpanFull()
                ->collapsible()
                ->visible(fn (Sertifikat $record) => Gate::allows('viewRiwayat', $record))
                ->schema([ViewEntry::make('riwayat')->hiddenLabel()->view('filament.sertifikat.riwayat')]),
        ]);
    }

    public static function getWidgets(): array
    {
        return [SertifikatStats::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSertifikats::route('/'),
            'view' => ViewSertifikat::route('/{record}'),
        ];
    }

    /** The one SPS link of the record (Pelatihan Awal: Beasiswa and Pelatihan in the same SPS). */
    private static function linkEntries(): Grid
    {
        return Grid::make(['default' => 1, 'sm' => 3])->schema([
            TextEntry::make('link')->label('Link SPS')
                ->state(fn (Sertifikat $record) => $record->hasLink() ? (Gate::allows('openLink', $record) ? 'Buka link SPS' : 'Tersedia') : null)
                ->placeholder('Belum diinput')
                ->helperText(fn (Sertifikat $record) => $record->jenisDiterbitkan())
                ->icon(fn (Sertifikat $record) => $record->hasLink() ? Heroicon::OutlinedArrowTopRightOnSquare : null)
                ->color(fn (Sertifikat $record) => $record->hasLink() ? 'primary' : null)
                ->url(fn (Sertifikat $record) => $record->hasLink() && Gate::allows('openLink', $record) ? $record->link : null, shouldOpenInNewTab: true),
            TextEntry::make('penginputLink.name')->label('Diinput oleh')->placeholder('-'),
            TextEntry::make('diinput_at')->label('Waktu input/pembaruan')->dateTime('d M Y H:i')->placeholder('-'),
        ]);
    }

    /** Admin Sertifikat sees what waits for processing; the others what waits for the recap. */
    private static function memprosesSertifikat(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->aktif && AccessConfig::allows('sertifikat.update_status', $user->role);
    }

    /** Date of the reference schedule, for sorting without copying it. */
    private static function tanggalSubquery(): Builder
    {
        return Kegiatan::query()->select('tanggal')->whereColumn('kegiatan.id', 'sertifikat.kegiatan_acuan_id');
    }
}
