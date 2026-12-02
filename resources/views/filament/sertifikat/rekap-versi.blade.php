@php
    /** @var \App\Domain\Sertifikat\Models\Sertifikat $sertifikat */
    $sertifikat = $getRecord();
    $versi = $sertifikat->rekap()->with('pengunggah')->get();
@endphp

<ul class="flex flex-col gap-2 text-sm" data-testid="sertifikat-rekap-versi">
    @foreach ($versi as $rekap)
        <li class="flex flex-wrap items-center justify-between gap-2 border-l-2 border-gray-200 pl-3 dark:border-white/10">
            <span class="min-w-0 break-words">
                <span class="font-medium text-gray-950 dark:text-white">Versi {{ $rekap->versi }}</span> · {{ $rekap->nama_asli }}
                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $rekap->pengunggah?->name ?? '-' }} · {{ $rekap->created_at->translatedFormat('d M Y H:i') }}@if ($loop->first) · terkini @endif</span>
            </span>
            <x-filament::link :href="route('rekap-presensi.download', $rekap)" icon="heroicon-o-arrow-down-tray" size="sm">Unduh</x-filament::link>
        </li>
    @endforeach
</ul>
