<?php

namespace App\Filament\Support;

use App\Domain\Master\Models\JenisKegiatan;
use App\Domain\Master\Models\KategoriPelatihan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Program\Actions\BuatProgramMantap;
use App\Domain\Program\Actions\CatatAktivitasProgram;
use App\Domain\Program\Actions\LaporkanKoordinasi;
use App\Domain\Program\Actions\PerbaruiNarahubungProgram;
use App\Domain\Program\Actions\TetapkanJadwalProgram;
use App\Domain\Program\Actions\UbahProgramMantap;
use App\Domain\Program\Enums\AktivitasProgram;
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
            ->modalDescription('Cukup data awal. Jadwal dan informasi teknis dilengkapi setelah mentor berkoordinasi dengan sekolah.')
            ->schema([
                Select::make('sekolah_id')->label('Sekolah mitra')->required()->searchable()
                    ->options(fn () => self::sekolahOptions())
                    ->helperText('Hanya sekolah yang sudah menyelesaikan pelatihan awal.')
                    ->visible($sekolah === null),
                Select::make('kategori_id')->label('Kelas pelatihan yang dipilih')->required()
                    ->options(fn () => self::kategoriOptions()),
                Select::make('mentor_id')->label('Mentor yang ditugaskan')->required()->searchable()
                    ->options(fn () => self::mentorOptions()),
                ...self::kontakFields(),
            ])
            ->action(function (Action $action, array $data) use ($sekolah) {
                RunsDomainAction::run($action, function () use ($sekolah, $data) {
                    $target = $sekolah !== null
                        ? $sekolah()
                        : Sekolah::query()->visibleTo(auth()->user())->findOrFail((int) $data['sekolah_id']);

                    app(BuatProgramMantap::class)->handle(auth()->user(), $target, $data);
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
                $after?->__invoke();
            });
    }

    public static function laporKoordinasi(?Closure $after = null): Action
    {
        $bersedia = fn (Get $get): bool => (string) $get('bersedia') === '1';

        return Action::make('laporKoordinasi')
            ->label('Lapor Hasil Koordinasi')
            ->icon('heroicon-o-paper-airplane')
            ->visible(fn (ProgramMantap $record) => Gate::allows('laporkanKoordinasi', $record))
            ->fillForm(fn (ProgramMantap $record) => [
                'bersedia' => $record->bersedia === null ? null : (string) (int) $record->bersedia,
                'jadwal_diinginkan' => $record->jadwal_diinginkan,
                'waktu_diinginkan' => $record->waktu_diinginkan,
                'jumlah_sesi_diusulkan' => $record->jumlah_sesi_diusulkan,
                'kebutuhan_teknis' => $record->kebutuhan_teknis,
                'tanggal_aktivitas' => today()->toDateString(),
            ])
            ->modalDescription('Dikirim ke Admin Pusat sebagai dasar penjadwalan. Ini belum jadwal resmi.')
            ->schema([
                Radio::make('bersedia')->label('Sekolah bersedia melaksanakan?')->required()->live()
                    ->options(['1' => 'Bersedia', '0' => 'Belum bersedia / masih dibahas']),
                Textarea::make('jadwal_diinginkan')->label('Pilihan hari dan tanggal')->rows(2)
                    ->visible($bersedia)->required($bersedia),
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
                $after?->__invoke();
            });
    }

    public static function catatAktivitas(?Closure $after = null): Action
    {
        $untukSesi = fn (Get $get): bool => AktivitasProgram::tryFrom((string) $get('aktivitas'))?->untukSesi() ?? false;

        return Action::make('catatAktivitas')
            ->label('Catat Aktivitas')
            ->icon('heroicon-o-clipboard-document-check')
            ->visible(fn (ProgramMantap $record) => Gate::allows('catatAktivitas', $record))
            ->fillForm(['tanggal_aktivitas' => today()->toDateString()])
            ->schema(fn (ProgramMantap $record) => [
                Select::make('aktivitas')->label('Jenis aktivitas')->required()->live()
                    ->options(self::aktivitasOptions($record)),
                Select::make('kegiatan_id')->label('Sesi')
                    ->options(fn () => $record->kegiatan()->whereIn('status', [StatusKegiatan::BelumDimulai->value, StatusKegiatan::SedangBerlangsung->value])->get()
                        ->mapWithKeys(fn ($k) => [$k->id => "{$k->nama_sesi} · {$k->tanggal->translatedFormat('d M Y')} · {$k->status->label()}"])->all())
                    ->visible($untukSesi)->required($untukSesi),
                DatePicker::make('tanggal_aktivitas')->label('Tanggal aktivitas')->required()->maxDate(today()),
                Textarea::make('catatan')->label('Catatan')->required()->rows(3)->maxLength(2000),
            ])
            ->action(function (Action $action, ProgramMantap $record, array $data) use ($after) {
                RunsDomainAction::run($action, fn () => app(CatatAktivitasProgram::class)->handle(auth()->user(), $record, $data), 'Aktivitas dicatat');
                $after?->__invoke();
            });
    }

    public static function tetapkanJadwal(?Closure $after = null): Action
    {
        return Action::make('tetapkanJadwal')
            ->label(fn (ProgramMantap $record) => $record->jumlah_sesi === null ? 'Tetapkan Jadwal' : 'Tambah Sesi / Ubah Jumlah')
            ->icon('heroicon-o-calendar-days')
            ->visible(fn (ProgramMantap $record) => Gate::allows('jadwalkan', $record))
            ->modalWidth('4xl')
            ->modalDescription(fn (ProgramMantap $record) => $record->jumlah_sesi === null
                ? "Usulan mentor: {$record->jumlah_sesi_diusulkan} sesi, {$record->jadwal_diinginkan}, {$record->waktu_diinginkan}."
                : 'Sesi yang sudah ada diubah lewat halaman sekolah (Jadwal Ulang / Ubah Detail).')
            ->fillForm(fn (ProgramMantap $record) => [
                'jumlah_sesi' => $record->jumlah_sesi ?? $record->jumlah_sesi_diusulkan,
                'sesi' => $record->jumlah_sesi === null ? [[]] : [],
            ])
            ->schema([
                TextInput::make('jumlah_sesi')->label('Jumlah sesi program')->required()->integer()->minValue(1)->maxValue(50),
                Select::make('jenis_kegiatan_id')->label('Jenis kegiatan')
                    ->required(fn (Get $get) => count($get('sesi') ?? []) > 0)
                    ->options(fn () => JenisKegiatan::query()->where('aktif', true)->orderBy('nama')->pluck('nama', 'id')->all()),
                Repeater::make('sesi')->label('Sesi yang dijadwalkan')
                    ->addActionLabel('Tambah sesi')
                    ->defaultItems(0)
                    ->columns(3)
                    ->helperText('Sesi lain dapat ditambahkan kemudian. Lokasi dan tautan boleh dikosongkan.')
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
            TextInput::make('narahubung_nama')->label('Nama narahubung (opsional)')->maxLength(255),
            TextInput::make('narahubung_wa')->label('Nomor WhatsApp narahubung (opsional)')->tel()->maxLength(30),
        ];
    }

    /** @return array<string, string> */
    private static function aktivitasOptions(ProgramMantap $record): array
    {
        $adaSesi = $record->jumlah_sesi !== null;

        return collect(AktivitasProgram::dicatatMentor())
            ->filter(fn (AktivitasProgram $a) => $adaSesi || ! $a->untukSesi())
            ->mapWithKeys(fn (AktivitasProgram $a) => [$a->value => $a->label()])
            ->all();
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
