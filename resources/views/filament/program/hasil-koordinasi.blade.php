@php
    /** @var \App\Domain\Program\Models\ProgramMantap $program */
    $program = $getRecord();
    $hasil = $program->hasil_koordinasi;
    $laporan = $program->laporanKoordinasiTerakhir();
@endphp

<div class="flex flex-col gap-3 text-sm" data-testid="program-hasil-koordinasi">
    @if ($hasil === null)
        <p class="text-gray-500 dark:text-gray-400">Belum ada hasil koordinasi yang dilaporkan.</p>
    @else
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::badge :color="$hasil->color()">{{ $hasil->label() }}</x-filament::badge>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400">
            Dilaporkan {{ $laporan?->penulis?->name ?? '-' }}
            · {{ ($program->dikoordinasikan_at ?? $laporan?->created_at)?->translatedFormat('d M Y H:i') ?? '-' }}
            @if ($laporan) · tanggal koordinasi {{ $laporan->tanggal_aktivitas->translatedFormat('d M Y') }}@endif
        </p>

        <dl class="grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2">
            @foreach ([
                'Pilihan hari dan tanggal' => $program->jadwal_diinginkan,
                'Waktu pelaksanaan' => $program->waktu_diinginkan,
                'Jumlah sesi diusulkan' => $program->jumlah_sesi_diusulkan,
                'Kebutuhan teknis' => $program->kebutuhan_teknis,
            ] as $label => $nilai)
                @if (filled($nilai))
                    <div>
                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="whitespace-pre-line break-words text-gray-950 dark:text-white">{{ $nilai }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>

        @if ($laporan?->catatan)
            <div>
                <p class="text-xs text-gray-500 dark:text-gray-400">Catatan</p>
                <p class="whitespace-pre-line break-words text-gray-700 dark:text-gray-300">{{ $laporan->catatan }}</p>
            </div>
        @endif
    @endif
</div>
