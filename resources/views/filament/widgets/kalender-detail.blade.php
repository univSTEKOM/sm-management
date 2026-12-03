@php
    /** @var \App\Domain\Jadwal\Models\Kegiatan $kegiatan */
    use App\Domain\Shared\Enums\StatusKegiatan;
    $batal = $kegiatan->status === StatusKegiatan::Dibatalkan;
@endphp

<div class="kal-detail space-y-4 py-1 text-sm" data-testid="kalender-detail" data-kegiatan-id="{{ $kegiatan->id }}">

    {{-- Badge baris atas: tahap + status --}}
    <div class="flex flex-wrap items-center gap-2">
        <x-filament::badge :color="$kegiatan->tahap->color()">
            {{ $kegiatan->tahap->label() }}
        </x-filament::badge>
        <x-filament::badge :color="$kegiatan->status->color()">
            @if ($batal) ✕ &nbsp;@endif{{ $kegiatan->status->label() }}
        </x-filament::badge>
    </div>

    @if ($batal)
        <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300">
            Kegiatan ini telah dibatalkan dan tidak akan dilaksanakan.
        </div>
    @endif

    {{-- Grid info utama --}}
    <dl class="divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-white/10 dark:border-white/10">
        <div class="grid grid-cols-3 gap-3 px-3.5 py-2.5">
            <dt class="font-medium text-gray-500 dark:text-gray-400">Sesi</dt>
            <dd class="col-span-2 {{ $batal ? 'line-through text-gray-400' : 'font-medium text-gray-900 dark:text-white' }}">
                {{ $kegiatan->labelSesi() }}
            </dd>
        </div>

        <div class="grid grid-cols-3 gap-3 px-3.5 py-2.5">
            <dt class="font-medium text-gray-500 dark:text-gray-400">Tanggal &amp; Waktu</dt>
            <dd class="col-span-2 text-gray-900 dark:text-white">
                @foreach ($kegiatan->hari() as $i => $hari)
                    <div @class(['mt-1' => $i > 0])>
                        {{ $hari['tanggal']->translatedFormat('l, d F Y') }}@if ($kegiatan->jumlahHari() === 2) <span class="text-xs text-gray-500 dark:text-gray-400">(hari ke-{{ $i + 1 }})</span>@endif
                    </div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $hari['mulai'] }} – {{ $hari['selesai'] }} WIB</div>
                @endforeach
            </dd>
        </div>

        <div class="grid grid-cols-3 gap-3 px-3.5 py-2.5">
            <dt class="font-medium text-gray-500 dark:text-gray-400">Cabang</dt>
            <dd class="col-span-2 text-gray-900 dark:text-white">{{ $kegiatan->sekolah->cabang?->nama ?? '-' }}</dd>
        </div>

        <div class="grid grid-cols-3 gap-3 px-3.5 py-2.5">
            <dt class="font-medium text-gray-500 dark:text-gray-400">Metode</dt>
            <dd class="col-span-2 text-gray-900 dark:text-white">{{ $kegiatan->metode?->nama ?? '-' }}</dd>
        </div>

        <div class="grid grid-cols-3 gap-3 px-3.5 py-2.5">
            <dt class="font-medium text-gray-500 dark:text-gray-400">Mentor pelaksana</dt>
            <dd class="col-span-2 text-gray-900 dark:text-white">{{ $kegiatan->mentorPelaksana?->name ?? '-' }}</dd>
        </div>

        @if ($bolehLihatDetail && (filled($kegiatan->lokasi) || filled($kegiatan->tautan_pertemuan) || filled($kegiatan->tautan_pendaftaran) || filled($kegiatan->tautan_presensi) || filled($kegiatan->tautan_zoom)))
            <div class="grid grid-cols-3 gap-3 px-3.5 py-2.5">
                <dt class="font-medium text-gray-500 dark:text-gray-400">Lokasi &amp; tautan</dt>
                <dd class="col-span-2 flex flex-col gap-1 text-gray-900 dark:text-white">
                    <x-kegiatan-teknis :kegiatan="$kegiatan" />
                </dd>
            </div>
        @endif
    </dl>
</div>
