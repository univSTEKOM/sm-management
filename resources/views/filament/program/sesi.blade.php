@php
    /** @var \App\Domain\Program\Models\ProgramMantap $program */
    $program = $getRecord();
    $sesi = $program->kegiatan()->with(['metode', 'mentorPelaksana'])->get();
@endphp

<div class="flex flex-col gap-3 text-sm" data-testid="program-sesi">
    @forelse ($sesi as $kegiatan)
        <div class="flex flex-col gap-1 rounded-lg border border-gray-200 p-3 dark:border-white/10">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-semibold text-gray-950 dark:text-white">{{ $kegiatan->nama_sesi }}</p>
                <x-filament::badge :color="$kegiatan->status->color()">{{ $kegiatan->status->label() }}</x-filament::badge>
            </div>
            <p class="text-gray-600 dark:text-gray-300">
                {{ $kegiatan->tanggal->translatedFormat('l, d M Y') }} ·
                {{ substr((string) $kegiatan->waktu_mulai, 0, 5) }}–{{ substr((string) $kegiatan->waktu_selesai, 0, 5) }} WIB ·
                {{ $kegiatan->metode->nama }} · {{ $kegiatan->mentorPelaksana?->name ?? '-' }}
            </p>
            @can('viewDetail', $kegiatan)
                <x-kegiatan-teknis :kegiatan="$kegiatan" />
            @endcan
        </div>
    @empty
        <p class="text-gray-500 dark:text-gray-400">Belum ada jadwal resmi.</p>
    @endforelse
</div>
