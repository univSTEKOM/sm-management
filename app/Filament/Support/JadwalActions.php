<?php

namespace App\Filament\Support;

use App\Domain\Jadwal\Actions\AssignPelaksanaKegiatan;
use App\Domain\Jadwal\Actions\CreateJadwalAwal;
use App\Domain\Jadwal\Actions\UpdateKegiatanDetail;
use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Jadwal\Models\KegiatanJadwalRiwayat;
use App\Domain\Laporan\Actions\AdminChangeStatus;
use App\Domain\Laporan\Actions\ReportKegiatan;
use App\Domain\Master\Models\AppSetting;
use App\Domain\Sekolah\Models\Sekolah;
use App\Domain\Shared\Enums\Role;
use App\Domain\Shared\Enums\StatusKegiatan;
use App\Domain\Shared\Enums\Tahap;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;

/**
 * Filament actions for creating and maintaining schedules. They only collect input and call the
 * domain actions (CreateJadwalAwal, AssignPelaksanaKegiatan, UpdateKegiatanDetail). Follow-up sessions
 * are created from their programme (ProgramMantapActions);
 * every rule and authorization check lives there.
 */
final class JadwalActions
{
    /** @param  Closure(): Sekolah  $sekolah */
    public static function tambahAwal(Closure $sekolah, ?Closure $after = null): Action
    {
        return Action::make('tambahAwal')
            ->label('Jadwalkan Pelatihan Awal')
            ->icon('heroicon-o-calendar-days')
            ->visible(fn () => Gate::allows('createAwal', $sekolah())
                && ! $sekolah()->kegiatan()->where('tahap', Tahap::Awal->value)->where('status', '<>', StatusKegiatan::Dibatalkan->value)->exists())
            ->modalDescription('Pelatihan awal diselenggarakan satu kali (1 atau 2 hari), offline di kampus pusat.')
            ->schema([
                Placeholder::make('lokasi_tetap')->label('Metode dan lokasi')
                    ->content(fn () => 'Offline — '.AppSetting::get(AppSetting::LOKASI_KAMPUS_PUSAT, '(lokasi kampus pusat belum diatur)')),
                ...self::waktuFields(),
                ...self::hariKeduaFields(),
                TextInput::make('detail_lokasi')->label('Detail ruang (opsional)')->maxLength(500),
                TextInput::make('tautan_pendaftaran')->label('Link Registrasi')->url()->maxLength(1000),
                TextInput::make('tautan_presensi')->label('Link Presensi')->url()->maxLength(1000),
                TextInput::make('tautan_zoom')->label('Link Zoom')->url()->maxLength(1000),
                ...self::pelaksanaField($sekolah),
                Textarea::make('keterangan')->label('Keterangan')->rows(2),
            ])
            ->action(function (Action $action, array $data) use ($sekolah, $after) {
                RunsDomainAction::run($action, fn () => app(CreateJadwalAwal::class)->handle(auth()->user(), $sekolah(), self::input($data)), 'Jadwal pelatihan awal dibuat');
                $after?->__invoke();
            });
    }

    public static function tunjukPelaksana(): Action
    {
        return Action::make('tunjukPelaksana')
            ->label('Tunjuk Pelaksana')
            ->icon('heroicon-o-user-circle')
            ->visible(fn (Kegiatan $record) => Gate::allows('assignPelaksana', $record))
            ->fillForm(fn (Kegiatan $record) => ['version' => $record->version])
            ->schema(fn (Kegiatan $record) => [
                Select::make('mentor_id')->label('Mentor pelaksana')->required()->searchable()
                    ->options(fn () => self::mentorOptions()->forget($record->mentor_pelaksana_id)->all()),
                Hidden::make('version'),
            ])
            ->action(function (Action $action, Kegiatan $record, array $data) {
                RunsDomainAction::run($action, fn () => app(AssignPelaksanaKegiatan::class)
                    ->handle(auth()->user(), $record, (int) $data['mentor_id'], isset($data['version']) ? (int) $data['version'] : null), 'Pelaksana ditunjuk');
            });
    }

    public static function ubahDetail(): Action
    {
        return Action::make('ubahDetail')
            ->label('Ubah Detail')
            ->icon('heroicon-o-pencil-square')
            ->visible(fn (Kegiatan $record) => Gate::allows('updateDetail', $record))
            ->fillForm(fn (Kegiatan $record) => [
                'nama_sesi' => $record->nama_sesi,
                'keterangan' => $record->keterangan,
                'tautan_pendaftaran' => $record->tautan_pendaftaran,
                'tautan_presensi' => $record->tautan_presensi,
                'tautan_zoom' => $record->tautan_zoom,
                'version' => $record->version,
            ])
            ->schema(fn (Kegiatan $record) => [
                TextInput::make('nama_sesi')->label('Nama sesi')->required()->maxLength(150)
                    ->visible($record->tahap === Tahap::TindakLanjut)
                    ->helperText('Nomor urut tidak berubah.'),
                Textarea::make('keterangan')->label('Keterangan')->rows(3),
                TextInput::make('tautan_pendaftaran')->label('Link Registrasi')->url()->maxLength(1000),
                TextInput::make('tautan_presensi')->label('Link Presensi')->url()->maxLength(1000),
                TextInput::make('tautan_zoom')->label('Link Zoom')->url()->maxLength(1000),
                Hidden::make('version'),
            ])
            ->action(function (Action $action, Kegiatan $record, array $data) {
                RunsDomainAction::run($action, function () use ($record, $data) {
                    $version = isset($data['version']) ? (int) $data['version'] : null;
                    unset($data['version']);
                    app(UpdateKegiatanDetail::class)->handle(auth()->user(), $record, $data, $version);
                }, 'Detail diperbarui');
            });
    }

    /** Correct or cancel an initial training; its status otherwise follows the schedule. */
    public static function ubahStatus(): Action
    {
        return Action::make('ubahStatus')
            ->label('Ubah Status')
            ->icon('heroicon-o-check-circle')
            ->visible(fn (Kegiatan $record) => $record->tahap === Tahap::Awal && Gate::allows('adminStatus', $record))
            ->fillForm(fn (Kegiatan $record) => ['status' => $record->status->value, 'version' => $record->version])
            ->schema([
                Select::make('status')->required()->selectablePlaceholder(false)->live()
                    ->options(collect(StatusKegiatan::cases())->mapWithKeys(fn (StatusKegiatan $s) => [$s->value => $s->label()])->all()),
                Textarea::make('catatan')->label('Catatan / alasan')->rows(3)
                    ->required(fn (Get $get) => $get('status') !== StatusKegiatan::Selesai->value)
                    ->helperText('Boleh kosong jika status Selesai.'),
                Hidden::make('version'),
            ])
            ->action(function (Action $action, Kegiatan $record, array $data) {
                RunsDomainAction::run($action, fn () => app(AdminChangeStatus::class)->handle(
                    auth()->user(),
                    $record,
                    StatusKegiatan::from($data['status']),
                    $data['catatan'] ?? null,
                    isset($data['version']) ? (int) $data['version'] : null,
                ), 'Status kegiatan diperbarui');
            });
    }

    /**
     * Session report from the admin panels (ReportKegiatan, `kegiatan.report`). Among admin roles
     * only Superadmin holds this ability (owner decision 30 Nov 2026: full access).
     */
    public static function laporSesi(): Action
    {
        return Action::make('laporSesi')
            ->label('Laporkan Status')
            ->icon('heroicon-o-clipboard-document-check')
            ->visible(fn (Kegiatan $record) => $record->tahap !== Tahap::Awal && Gate::allows('report', $record))
            ->fillForm(fn (Kegiatan $record) => ['status' => $record->status->value, 'version' => $record->version])
            ->schema([
                Select::make('status')->required()->selectablePlaceholder(false)
                    ->options(collect(StatusKegiatan::cases())->mapWithKeys(fn (StatusKegiatan $s) => [$s->value => $s->label()])->all()),
                Textarea::make('catatan')->label('Catatan')->rows(3)->required(),
                Hidden::make('version'),
            ])
            ->action(function (Action $action, Kegiatan $record, array $data) {
                RunsDomainAction::run($action, fn () => app(ReportKegiatan::class)->handle(
                    auth()->user(),
                    $record,
                    StatusKegiatan::from($data['status']),
                    (string) $data['catatan'],
                    isset($data['version']) ? (int) $data['version'] : null,
                ), 'Status kegiatan diperbarui');
            });
    }

    /** BR-ACT-06: every schedule version, who changed it and why. */
    public static function riwayat(): Action
    {
        return Action::make('riwayatJadwal')
            ->label('Riwayat Jadwal')
            ->icon('heroicon-o-clock')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalContent(fn (Kegiatan $record) => new HtmlString(self::riwayatHtml($record)));
    }

    public static function riwayatHtml(Kegiatan $record): string
    {
        $rows = $record->riwayatJadwal()->get()->map(function (KegiatanJadwalRiwayat $r) {
            $oleh = User::query()->find($r->diubah_oleh)->name ?? '—';

            return '<li><strong>Versi '.e($r->versi).'</strong> · '.e($r->created_at->translatedFormat('d M Y H:i')).' · '.e($oleh)
                .'<br>'.e(self::ringkas($r->sebelum)).' → '.e(self::ringkas($r->sesudah))
                .'<br><em>Alasan: '.e($r->alasan).'</em></li>';
        });

        return $rows->isEmpty()
            ? '<p>Jadwal belum pernah diubah.</p>'
            : '<ul class="space-y-3 text-sm">'.$rows->implode('').'</ul>';
    }

    /** @param  array<string, mixed>  $data */
    private static function ringkas(array $data): string
    {
        return collect($data)->only(['tanggal', 'waktu_mulai', 'waktu_selesai', 'lokasi', 'tautan_pertemuan'])
            ->filter(fn ($v) => filled($v))->map(fn ($v, $k) => str_replace('_', ' ', $k).': '.$v)->implode('; ');
    }

    /**
     * Owner decision 2 Dec 2026: an initial training lasts 2 days (default) or 1 day; day 2 has its
     * own date and hours. The fields above (tanggal, mulai, selesai) are day 1.
     *
     * @return array<int, mixed>
     */
    public static function hariKeduaFields(): array
    {
        $duaHari = fn (Get $get): bool => (string) $get('lama_hari') === '2';

        return [
            Radio::make('lama_hari')->label('Lama pelatihan')->inline()->required()->live()->default('2')
                ->options(['1' => '1 hari', '2' => '2 hari']),
            DatePicker::make('tanggal_hari2')->label('Tanggal hari ke-2')
                ->visible($duaHari)->required($duaHari)
                ->minDate(fn (Get $get) => filled($get('tanggal')) ? Carbon::parse($get('tanggal'))->addDay() : null)
                ->helperText('Biasanya sehari setelah hari ke-1.'),
            TimePicker::make('waktu_mulai_hari2')->label('Mulai hari ke-2')->seconds(false)
                ->visible($duaHari)->required($duaHari),
            TimePicker::make('waktu_selesai_hari2')->label('Selesai hari ke-2')->seconds(false)
                ->visible($duaHari)->required($duaHari)->after('waktu_mulai_hari2'),
        ];
    }

    /** @return array<int, mixed> */
    public static function waktuFields(): array
    {
        return [
            DatePicker::make('tanggal')->required(),
            TimePicker::make('waktu_mulai')->label('Mulai')->seconds(false)->required(),
            TimePicker::make('waktu_selesai')->label('Selesai')->seconds(false)->required()->after('waktu_mulai'),
        ];
    }

    /**
     * Only Superadmin and Admin Pusat may choose an executor other than the responsible mentor.
     *
     * @param  Closure(): Sekolah  $sekolah
     * @return array<int, mixed>
     */
    private static function pelaksanaField(Closure $sekolah): array
    {
        return [
            Select::make('mentor_pelaksana_id')->label('Mentor pelaksana')->searchable()
                ->placeholder('Mentor penanggung jawab')
                ->helperText('Kosongkan untuk memakai mentor penanggung jawab sekolah, jika ada.')
                ->options(fn () => self::mentorOptions()->all())
                ->visible(fn () => Gate::allows('assignPelaksanaBaru', $sekolah())),
        ];
    }

    /** @return Collection<int, string> */
    private static function mentorOptions(): Collection
    {
        return User::query()->where('role', Role::Mentor->value)->where('aktif', true)->orderBy('name')->pluck('name', 'id');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function input(array $data): array
    {
        foreach (['waktu_mulai', 'waktu_selesai', 'waktu_mulai_hari2', 'waktu_selesai_hari2'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = substr((string) $data[$key], 0, 5);
            }
        }

        return $data;
    }
}
