<?php

namespace App\Filament\Admin\Resources\Sertifikats\Widgets;

use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;
use App\Domain\Sertifikat\Models\Sertifikat;
use App\Filament\Admin\Resources\Sertifikats\SertifikatResource;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Summary above the Pengelolaan Sertifikat list; each card opens the list filtered by status. */
class SertifikatStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return SertifikatResource::canViewAny();
    }

    protected function getColumns(): int|array
    {
        return ['default' => 1, 'sm' => 2, 'lg' => 5];
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        /** @var User $user */
        $user = auth()->user();

        $jumlah = Sertifikat::query()->visibleTo($user)->pelatihanSelesai()
            ->selectRaw('status_proses, count(*) as total')->groupBy('status_proses')
            ->toBase()->pluck('total', 'status_proses');

        $label = [
            StatusProsesSertifikat::MenungguRekap->value => 'Menunggu rekap presensi',
            StatusProsesSertifikat::RekapTersedia->value => 'Rekap presensi tersedia',
            StatusProsesSertifikat::Diproses->value => 'Sertifikat sedang diproses',
            StatusProsesSertifikat::Tersedia->value => 'Sertifikat selesai',
        ];

        return [
            Stat::make('Total pelatihan', (int) $jumlah->sum())->url(SertifikatResource::getUrl('index')),
            ...array_map(
                fn (StatusProsesSertifikat $status) => Stat::make($label[$status->value], (int) ($jumlah[$status->value] ?? 0))
                    ->color($status->color())
                    ->url(SertifikatResource::getUrl('index', ['filters' => ['status_proses' => ['value' => $status->value]]])),
                StatusProsesSertifikat::cases(),
            ),
        ];
    }
}
