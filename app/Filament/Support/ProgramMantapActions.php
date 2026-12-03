<?php

namespace App\Filament\Support;

use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Actions\BuatProgramMantap;
use App\Domain\Program\Actions\CatatAktivitasProgram;
use App\Domain\Program\Actions\LaporkanKoordinasi;
use App\Domain\Program\Actions\PerbaruiNarahubungProgram;
use App\Domain\Program\Actions\TetapkanJadwalProgram;
use App\Domain\Program\Actions\UbahProgramMantap;
use App\Domain\Program\Enums\AktivitasProgram;
use App\Domain\Program\Enums\HasilKoordinasi;
use App\Domain\Program\Models\ProgramMantap;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\Role;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Models\User;
use App\Support\Authorization\AccessConfig;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Filament actions for Pelatihan Sekolah Mantap programmes. They only collect input and call the
 * App\Domain\Program actions; every rule and authorization check lives there. The same actions are
 * used as table row actions and as page header actions (pass a resolver for the latter).
 */
final class ProgramMantapActions
{
    /**
     * Initial data only: no date, link or other technical detail.
     *
     * @param  (Closure(): Sekolah)|null  $sekolah  fixed school; otherwise the form asks for it
     */
    public static function buat(?Closure $sekolah = null): Action
    {
        return Action::make('buatProgram')
            ->label('Buat Program Sekolah Mantap')
            ->icon('heroicon-o-plus')
            ->visible(function () use ($sekolah) {
                if ($sekolah !== null) {
                    return Gate::allows('createProgram', $sekolah());
                }

                $user = auth()->user();

                return $user !== null && AccessConfig::allows('program_mantap.manage', $user->role);
            })
            ->modalDescription('Satu sekolah boleh memilih beberapa kelas sekaligus; setiap kelas menjadi program sendiri. Jadwal dan informasi teknis dilengkapi setelah mentor berkoordinasi dengan sekolah.')
            ->modalWidth('3xl')
            ->schema([
                Select::make('sekolah_id')->label('Sekolah mitra')->required()->searchable()
                    ->options(fn () => self::sekolahOptions())
                    ->helperText('Hanya sekolah yang sudah menyelesaikan pelatihan awal.')
                    ->visible($sekolah === null),
                // Owner clarification 2 Dec 2026: several classes at once, one programme each.
                Repeater::make('kelas')->label('Kelas pelatihan yang dipilih')
                    ->schema([
                        Select::make('kategori_id')->label('Kelas pelatihan')->required()
                            ->options(fn () => self::kategoriOptions())
                            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                            ->live()
                            // The mentor who teaches this class is filled in (still changeable).
                            ->afterStateUpdated(fn ($state, Set $set) => $set('mentor_id', self::mentorKelas($state))),
                        Select::make('mentor_id')->label('Mentor yang ditugaskan')->required()->searchable()
                            ->options(fn () => self::mentorOptions())
                            ->helperText(fn (Get $get) => self::keteranganMentorKelas($get('kategori_id'))),
                    ])
                    ->columns(2)
                    ->defaultItems(1)->minItems(1)->maxItems(20)
                    ->addActionLabel('+ Tambah kelas')
                    ->reorderable(false),
                ...self::kontakFields(),
            ])
            ->action(function (Action $action, array $data) use ($sekolah) {
                RunsDomainAction::run($action, function () use ($sekolah, $data) {
                    $target = $sekolah !== null
                        ? $sekolah()
                        : Sekolah::query()->visibleTo(auth()->user())->findOrFail((int) $data['sekolah_id']);

                    app(BuatProgramMantap::class)->handleBanyak(auth()->user(), $target, array_values($data['kelas'] ?? []), $data);
                }, 'Program dibuat. Status: Menunggu Koordinasi');
            });
    }

    public static function ubah(?Closure $after = null): Action
    {
        return Action::make('ubahProgram')
            ->label('Ubah Data')
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->visible(fn (ProgramMantap $record) => Gate::allows('manage', $record))
            ->fillForm(fn (ProgramMantap $record) => $record->only(['kategori_id', 'mentor_id']))
            ->schema(fn (ProgramMantap $record) => [
                Select::make('kategori_id')->label('Kelas pelatihan')->required()
                    ->options(fn () => self::kategoriOptions($record->kategori_id)),
                Select::make('mentor_id')->label('Mentor yang ditugaskan')->required()->searchable()
                    ->options(fn () => self::mentorOptions($record->mentor_id))
                    ->helperText('Sesi yang belum selesai ikut berpindah ke mentor baru.'),
            ])
            ->action(function (Action $action, ProgramMantap $record, array $data) use ($after) {
                RunsDomainAction::run($action, fn () => app(UbahProgramMantap::class)->handle(auth()->user(), $record, $data), 'Data program diperbarui');
                $after?->__invoke();
            });
    }

    public static function narahubung(?Closure $after = null): Action
    {
        return Action::make('perbaruiNarahubung')
            ->label('Perbarui Narahubung')
            ->icon('heroicon-o-phone')
            ->color('gray')
            ->visible(fn (ProgramMantap $record) => Gate::allows('updateKontak', $record))
            ->fillForm(fn (ProgramMantap $record) => $record->only(['narahubung_nama', 'narahubung_wa']))
            ->modalDescription('Narahubung untuk program ini. Kosongkan untuk memakai narahubung utama sekolah.')
            ->schema(self::kontakFields())
            ->action(function (Action $action, ProgramMantap $record, array $data) use ($after) {
                RunsDomainAction::run($action, fn () => app(PerbaruiNarahubungProgram::class)->handle(auth()->user(), $record, $data), 'Narahubung diperbarui');
                $record->refresh();
                $after?->__invoke();
            });
    }

    public static function laporKoordinasi(?Closure $after = null): Action
    {
        $bersedia = fn (Get $get): bool => $get('hasil_koordinasi') === HasilKoordinasi::Bersedia->value;
        $mintaJadwal = fn (Get $get): bool => $get('hasil_koordinasi') === HasilKoordinasi::MintaPerubahanJadwal->value;

        return Action::make('laporKoordinasi')
            ->label(fn (ProgramMantap $record) => $record->hasil_koordinasi === null ? 'Laporkan Hasil Koordinasi' : 'Perbarui Hasil Koordinasi')
            ->icon('heroicon-o-paper-airplane')
            ->visible(fn (ProgramMantap $record) => Gate::allows('laporkanKoordinasi', $record))
            ->modalHeading('Hasil Koordinasi')
            ->fillForm(fn (ProgramMantap $record) => [
                'hasil_koordinasi' => $record->hasil_koordinasi?->value,
                'jadwal_diinginkan' => $record->jadwal_diinginkan,
                'waktu_diinginkan' => $record->waktu_diinginkan,
                'jumlah_sesi_diusulkan' => $record->jumlah_sesi_diusulkan,
                'kebutuhan_teknis' => $record->kebutuhan_teknis,
                'tanggal_aktivitas' => today()->toDateString(),
            ])
            ->modalDescription('Kesimpulan koordinasi dengan pihak sekolah, dikirim ke Admin Pusat sebagai dasar tindak lanjut. Ini belum jadwal resmi. Proses menghubungi sekolah dicatat lewat "Catat Aktivitas".')
            ->schema([
                Radio::make('hasil_koordinasi')->label('Hasil koordinasi')->required()->live()
                    ->options(HasilKoordinasi::options()),
                Textarea::make('jadwal_diinginkan')->label(fn (Get $get) => $mintaJadwal($get) ? 'Jadwal yang diminta sekolah (opsional)' : 'Pilihan hari dan tanggal')->rows(2)
                    ->visible(fn (Get $get) => $bersedia($get) || $mintaJadwal($get))->required($bersedia),
                TextInput::make('waktu_diinginkan')->label('Waktu pelaksanaan')->maxLength(255)
                    ->visible($bersedia)->required($bersedia),
                TextInput::make('jumlah_sesi_diusulkan')->label('Jumlah sesi pelatihan')->integer()->minValue(1)->maxValue(50)
                    ->visible($bersedia)->required($bersedia),
                Textarea::make('kebutuhan_teknis')->label('Kebutuhan teknis (opsional)')->rows(2)->visible($bersedia),
                DatePicker::make('tanggal_aktivitas')->label('Tanggal koordinasi')->required()->maxDate(today()),
                Textarea::make('catatan')->label('Catatan')->required()->rows(3)->maxLength(2000),
            ])
            ->action(function (Action $action, ProgramMantap $record, array $data) use ($after) {
                RunsDomainAction::run($action, fn () => app(LaporkanKoordinasi::class)->handle(auth()->user(), $record, $data), 'Laporan koordinasi dikirim');
                $record->refresh();
                $after?->__invoke();
            });
    }

    /**
     * Track record of the mentor's work (owner decision 2 Dec 2026): kind, date, note. It never
     * changes the programme status; sessions are reported in Kegiatan Saya.
     */
    public static function catatAktivitas(?Closure $after = null): Action
    {
        return Action::make('catatAktivitas')
            ->label('Catat Aktivitas')
            ->icon('heroicon-o-plus')
            ->color('gray')
            ->visible(fn (ProgramMantap $record) => Gate::allows('catatAktivitas', $record))
            ->modalHeading('Catat Aktivitas')
            ->modalDescription('Rekam jejak komunikasi dan pekerjaan Anda. Tidak mengubah status program; kesimpulan koordinasi dilaporkan lewat "Hasil Koordinasi".')
            ->fillForm(['tanggal_aktivitas' => today()->toDateString()])
            ->schema([
                Select::make('aktivitas')->label('Jenis aktivitas')->required()->native(false)
                    ->options(collect(AktivitasProgram::aktivitasMentor())->mapWithKeys(fn (AktivitasProgram $a) => [$a->value => $a->label()])->all()),
                DatePicker::make('tanggal_aktivitas')->label('Tanggal aktivitas')->required()->maxDate(today()),
                Textarea::make('catatan')->label('Catatan')->required()->rows(3)->maxLength(2000),
            ])
            ->action(function (Action $action, ProgramMantap $record, array $data) use ($after) {
                RunsDomainAction::run($action, fn () => app(CatatAktivitasProgram::class)->handle(auth()->user(), $record, $data), 'Aktivitas dicatat');
                $record->refresh();
                $after?->__invoke();
            });
    }

    public static function tetapkanJadwal(?Closure $after = null): Action
    {
        return Action::make('tetapkanJadwal')
            ->label(fn (ProgramMantap $record) => $record->jumlah_sesi === null ? 'Tetapkan Jadwal' : 'Tambah Sesi')
            ->icon('heroicon-o-calendar-days')
            ->visible(fn (ProgramMantap $record) => Gate::allows('jadwalkan', $record))
            ->modalWidth('4xl')
            ->modalDescription(fn (ProgramMantap $record) => $record->jumlah_sesi === null
                ? "Usulan mentor: {$record->jumlah_sesi_diusulkan} sesi, {$record->jadwal_diinginkan}, {$record->waktu_diinginkan}."
                : 'Sudah terjadwal '.self::sesiTerjadwal($record)." dari {$record->jumlah_sesi} sesi. Tambahkan sesi baru di bawah, atau ubah total sesi program. "
                    .'Tanggal sesi yang sudah ada diubah dari halaman sekolah (Jadwal Ulang).')
            ->fillForm(fn (ProgramMantap $record) => [
                'jumlah_sesi' => $record->jumlah_sesi ?? $record->jumlah_sesi_diusulkan,
                'sesi' => $record->jumlah_sesi === null ? [[]] : [],
            ])
            ->schema([
                TextInput::make('jumlah_sesi')->label('Total sesi program')->required()->integer()->minValue(1)->maxValue(50)
                    ->helperText(fn (ProgramMantap $record) => $record->jumlah_sesi === null
                        ? 'Jumlah seluruh sesi yang akan dilaksanakan. Tidak harus dijadwalkan semua sekarang.'
                        : 'Termasuk '.self::sesiTerjadwal($record).' sesi yang sudah terjadwal; tidak boleh lebih kecil dari itu.'),
                Repeater::make('sesi')->label(fn (ProgramMantap $record) => $record->jumlah_sesi === null ? 'Sesi yang dijadwalkan sekarang' : 'Sesi baru')
                    ->addActionLabel('Tambah sesi')
                    ->defaultItems(0)
                    ->columns(3)
                    ->helperText(fn (ProgramMantap $record) => $record->jumlah_sesi === null
                        ? 'Minimal satu sesi. Sisa sesi dapat ditambahkan kemudian. Lokasi dan tautan boleh dikosongkan.'
                        : 'Kosongkan jika hanya mengubah total sesi. Lokasi dan tautan boleh dikosongkan.')
                    ->schema([
                        DatePicker::make('tanggal')->required(),
                        TimePicker::make('waktu_mulai')->label('Mulai')->seconds(false)->required(),
                        TimePicker::make('waktu_selesai')->label('Selesai')->seconds(false)->required()->after('waktu_mulai'),
                        Select::make('metode_id')->label('Metode')->required()->live()
                            ->options(fn () => MetodeKegiatan::query()->where('aktif', true)->orderBy('nama')->pluck('nama', 'id')->all()),
                        TextInput::make('nama_sesi')->label('Nama sesi (opsional)')->maxLength(150),
                        TextInput::make('lokasi')->label('Lokasi (opsional)')->maxLength(1000)
                            ->visible(fn (Get $get) => (bool) self::metode($get('metode_id'))?->butuh_lokasi),
                        TextInput::make('tautan_pendaftaran')->label('Link Registrasi (opsional)')->url()->maxLength(1000),
                        TextInput::make('tautan_presensi')->label('Link Presensi (opsional)')->url()->maxLength(1000),
                        TextInput::make('tautan_zoom')->label('Link Zoom (opsional)')->url()->maxLength(1000)
                            ->visible(fn (Get $get) => (bool) self::metode($get('metode_id'))?->butuh_tautan),
                        Textarea::make('keterangan')->label('Informasi tambahan (opsional)')->rows(2)->columnSpanFull(),
                    ]),
            ])
            ->action(function (Action $action, ProgramMantap $record, array $data) use ($after) {
                RunsDomainAction::run($action, function () use ($record, $data) {
                    $data['sesi'] = array_map(JadwalActions::input(...), array_values($data['sesi'] ?? []));
                    app(TetapkanJadwalProgram::class)->handle(auth()->user(), $record, $data);
                }, 'Jadwal resmi ditetapkan');
                $after?->__invoke();
            });
    }

    /** @return array<int, mixed> */
    private static function kontakFields(): array
    {
        return [
            TextInput::make('narahubung_nama')->label('Nama narahubung (opsional)')->maxLength(255)
                ->helperText('Kosongkan untuk memakai narahubung utama sekolah.'),
            TextInput::make('narahubung_wa')->label('Nomor WhatsApp narahubung (opsional)')->tel()->maxLength(30),
        ];
    }

    /** Sessions already scheduled for the programme (cancelled ones excluded). */
    private static function sesiTerjadwal(ProgramMantap $record): int
    {
        return $record->kegiatan()->where('status', '<>', StatusKegiatan::Dibatalkan->value)->count();
    }

    private static function metode(mixed $id): ?MetodeKegiatan
    {
        return $id ? MetodeKegiatan::query()->find($id) : null;
    }

    /** @return array<int, string> */
    private static function sekolahOptions(): array
    {
        return Sekolah::query()->visibleTo(auth()->user())
            ->whereNull('diarsipkan_at')
            ->whereHas('kegiatan', fn ($q) => $q->where('tahap', Tahap::Awal->value)->where('status', StatusKegiatan::Selesai->value))
            ->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /** First active mentor (by name) who teaches the class, if any. */
    private static function mentorKelas(mixed $kategoriId): ?int
    {
        return filled($kategoriId) ? self::mentorPengampu((int) $kategoriId)->keys()->first() : null;
    }

    private static function keteranganMentorKelas(mixed $kategoriId): ?string
    {
        if (blank($kategoriId)) {
            return null;
        }

        $nama = self::mentorPengampu((int) $kategoriId);

        return match ($nama->count()) {
            0 => 'Belum ada mentor yang mengampu kelas ini (atur di menu Pengguna).',
            1 => 'Pengampu kelas ini: '.$nama->first().'.',
            default => 'Pengampu kelas ini: '.$nama->implode(', ').'.',
        };
    }

    /** @return Collection<int, string> active mentors teaching the class, id => name */
    private static function mentorPengampu(int $kategoriId): Collection
    {
        return User::query()
            ->where('role', Role::Mentor->value)->where('aktif', true)
            ->where('kategori_id', $kategoriId)
            ->orderBy('name')->pluck('name', 'id');
    }

    /** @return array<int, string> */
    private static function kategoriOptions(?int $termasuk = null): array
    {
        return KategoriPelatihan::query()
            ->where(fn ($q) => $q->where('aktif', true)->when($termasuk, fn ($w, $id) => $w->orWhere('id', $id)))
            ->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /** @return array<int, string> */
    private static function mentorOptions(?int $termasuk = null): array
    {
        return User::query()->where('role', Role::Mentor->value)
            ->where(fn ($q) => $q->where('aktif', true)->when($termasuk, fn ($w, $id) => $w->orWhere('id', $id)))
            ->orderBy('name')->pluck('name', 'id')->all();
    }
}
