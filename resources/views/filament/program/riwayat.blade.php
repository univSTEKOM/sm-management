@php
    /** @var \App\Domain\Program\Models\ProgramMantap $program */
    $program = $getRecord();
    $riwayat = $program->log()->with(['penulis', 'kegiatan'])->get();
@endphp

<ol class="flex flex-col gap-3 text-sm" data-testid="program-riwayat">
    @foreach ($riwayat as $log)
        <li class="flex flex-col gap-1 border-l-2 border-gray-200 pl-3 dark:border-white/10">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-semibold text-gray-950 dark:text-white">{{ $log->aktivitas->label() }}@if ($log->kegiatan) · {{ $log->kegiatan->nama_sesi }}@endif</span>
                <x-filament::badge :color="$log->status_sesudah->color()">{{ $log->status_sesudah->label() }}</x-filament::badge>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ $log->tanggal_aktivitas->translatedFormat('d M Y') }} · dicatat {{ $log->penulis?->name ?? '-' }} pada {{ $log->created_at->translatedFormat('d M Y H:i') }}
            </p>
            @if ($log->catatan)
                <p class="whitespace-pre-line break-words text-gray-700 dark:text-gray-300">{{ $log->catatan }}</p>
            @endif
        </li>
    @endforeach
</ol>
