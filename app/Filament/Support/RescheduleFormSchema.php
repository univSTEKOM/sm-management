<?php

namespace App\Filament\Support;

use App\Domain\Jadwal\Models\Kegiatan;
use App\Domain\Master\Models\MetodeKegiatan;
use App\Domain\Shared\Enums\Tahap;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;

/** Shared "Jadwal Ulang" form (schedule tables and calendar). Rules are enforced in RescheduleKegiatan. */
final class RescheduleFormSchema
{
    /** @return array<int, mixed> */
    public static function components(): array
    {
        return [
            DatePicker::make('tanggal')->required()->native(false)->displayFormat('d M Y'),
            TimePicker::make('waktu_mulai')->label('Mulai')->seconds(false)->required(),
            TimePicker::make('waktu_selesai')->label('Selesai')->seconds(false)->required(),
            // Owner decision 2 Dec 2026: initial training lasts 1 or 2 days.
            // Read from the form state: the calendar opens this form without a bound record.
            Hidden::make('tahap'),
            Group::make(JadwalActions::hariKeduaFields())
                ->visible(fn (Get $get) => $get('tahap') === Tahap::Awal->value),
            Select::make('metode_id')
                ->label('Metode')
                ->options(fn () => MetodeKegiatan::query()->where('aktif', true)->pluck('nama', 'id')->all())
                ->visible(fn (?Kegiatan $record) => $record?->tahap !== Tahap::Awal),
            TextInput::make('lokasi')->maxLength(1000),
            TextInput::make('tautan_pertemuan')->label('Tautan pertemuan')->url()->maxLength(1000),
            Textarea::make('alasan')->label('Alasan perubahan')->required(),
            Hidden::make('version'),
        ];
    }

    /** @return array<string, mixed> */
    public static function fill(Kegiatan $kegiatan): array
    {
        return [
            'tanggal' => $kegiatan->tanggal->toDateString(),
            'waktu_mulai' => substr((string) $kegiatan->waktu_mulai, 0, 5),
            'waktu_selesai' => substr((string) $kegiatan->waktu_selesai, 0, 5),
            'metode_id' => $kegiatan->metode_id,
            'lokasi' => $kegiatan->lokasi,
            'tautan_pertemuan' => $kegiatan->tautan_pertemuan,
            'version' => $kegiatan->version,
            'tahap' => $kegiatan->tahap->value,
        ] + ($kegiatan->tahap === Tahap::Awal ? [
            'lama_hari' => (string) $kegiatan->jumlahHari(),
            'tanggal_hari2' => $kegiatan->tanggal_hari2?->toDateString(),
            'waktu_mulai_hari2' => $kegiatan->waktu_mulai_hari2 === null ? null : substr((string) $kegiatan->waktu_mulai_hari2, 0, 5),
            'waktu_selesai_hari2' => $kegiatan->waktu_selesai_hari2 === null ? null : substr((string) $kegiatan->waktu_selesai_hari2, 0, 5),
        ] : []);
    }

    /** @param array<string, mixed> $data */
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
