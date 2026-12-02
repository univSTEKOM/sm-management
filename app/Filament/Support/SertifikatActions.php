<?php

namespace App\Filament\Support;

use App\Domain\Sertifikat\Actions\SimpanLinkSertifikat;
use App\Domain\Sertifikat\Actions\UnggahRekapPresensi;
use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Domain\Sertifikat\Models\SertifikatRekap;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Actions of Pengelolaan Sertifikat. Each one only calls a domain action
 * (App\Domain\Sertifikat\Actions); visibility mirrors SertifikatPolicy, which the domain action
 * checks again, so a hidden button is never the only guard.
 */
final class SertifikatActions
{
    public static function unggahRekap(): Action
    {
        return Action::make('unggahRekap')
            ->label(fn (Sertifikat $record) => $record->rekapTerkini === null ? 'Unggah Rekap' : 'Ganti File Rekap')
            ->icon('heroicon-o-arrow-up-tray')
            ->visible(fn (Sertifikat $record) => Gate::allows('uploadRekap', $record))
            ->modalHeading(fn (Sertifikat $record) => $record->rekapTerkini === null ? 'Unggah rekap presensi' : 'Ganti file rekap presensi')
            ->modalDescription(fn (Sertifikat $record) => $record->rekapTerkini === null
                ? 'Admin Sertifikat menerima notifikasi setelah file diunggah.'
                : 'File lama tetap disimpan di riwayat untuk keperluan audit.')
            ->schema([
                FileUpload::make('file')
                    ->label('File rekap presensi')
                    ->disk(SertifikatRekap::DISK)
                    ->directory(SertifikatRekap::DIREKTORI)
                    ->visibility('private')
                    ->acceptedFileTypes(SertifikatRekap::MIME)
                    ->rules(['extensions:'.implode(',', SertifikatRekap::EKSTENSI)])
                    ->maxSize(20480)
                    ->storeFileNamesIn('nama_asli')
                    ->helperText('PDF, XLS, XLSX, atau CSV, maksimal 20 MB.')
                    ->required(),
                Hidden::make('nama_asli'),
            ])
            ->action(function (Action $action, Sertifikat $record, array $data): void {
                $path = (string) (is_array($data['file']) ? array_values($data['file'])[0] : $data['file']);
                $namaAsli = filled($data['nama_asli'] ?? null) ? (string) $data['nama_asli'] : basename($path);
                $disk = Storage::disk(SertifikatRekap::DISK);
                $berhasil = false;

                try {
                    RunsDomainAction::run($action, function () use ($record, $path, $namaAsli, $disk, &$berhasil): void {
                        app(UnggahRekapPresensi::class)->handle(auth()->user(), $record, $path, $namaAsli, $disk->exists($path) ? $disk->size($path) : null);
                        $berhasil = true;
                    }, 'Rekap presensi diunggah');
                } finally {
                    // A refused upload leaves no orphan file on the private disk.
                    if (! $berhasil) {
                        $disk->delete($path);
                    }
                }

                $record->refresh();
            });
    }

    public static function unduhRekap(): Action
    {
        return Action::make('unduhRekap')
            ->label('Unduh Rekap')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn (Sertifikat $record) => $record->rekapTerkini !== null && Gate::allows('downloadRekap', $record))
            ->tooltip(fn (Sertifikat $record) => $record->status_proses === StatusProsesSertifikat::RekapTersedia && Gate::allows('updateStatus', $record)
                ? 'Unduhan pertama Anda otomatis mengubah status menjadi "Sertifikat Sedang Diproses".'
                : null)
            // The status changes in the download endpoint (UnduhRekapPresensi), never here; the page only
            // re-renders afterwards to show it.
            ->url(fn (Sertifikat $record) => $record->rekapTerkini === null ? null : route('rekap-presensi.download', $record->rekapTerkini))
            ->extraAttributes(['x-on:click' => 'setTimeout(() => $wire.$refresh(), 1500)']);
    }

    public static function simpanLink(): Action
    {
        return Action::make('simpanLink')
            ->label(fn (Sertifikat $record) => $record->hasLink() ? 'Ganti Link SPS' : 'Input Link SPS')
            ->icon('heroicon-o-link')
            ->color(fn (Sertifikat $record) => $record->hasLink() ? 'gray' : 'primary')
            ->visible(fn (Sertifikat $record) => in_array($record->status_proses, [StatusProsesSertifikat::Diproses, StatusProsesSertifikat::Tersedia], true)
                && Gate::allows('manageLink', $record))
            ->modalHeading(fn (Sertifikat $record) => $record->hasLink() ? 'Ganti link SPS' : 'Input link SPS')
            ->modalDescription(fn (Sertifikat $record) => 'Satu SPS untuk '.$record->jenisDiterbitkan().'.')
            ->fillForm(fn (Sertifikat $record) => ['link' => $record->link])
            ->schema([
                TextInput::make('link')->label('Link SPS')->required()->url()->maxLength(2000)
                    ->placeholder('https://')
                    ->helperText('Tautan SPS berisi kumpulan sertifikat peserta. Setelah disimpan, status otomatis menjadi "Sertifikat Tersedia". Perubahan tercatat di riwayat.'),
            ])
            ->action(function (Action $action, Sertifikat $record, array $data): void {
                RunsDomainAction::run($action, fn () => app(SimpanLinkSertifikat::class)->handle(
                    auth()->user(),
                    $record,
                    (string) $data['link'],
                ), 'Link SPS disimpan');

                $record->refresh();
            });
    }
}
