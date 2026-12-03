@php
    $statusTone = [
        'belum_dimulai' => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200',
        'sedang_berlangsung' => 'bg-sky-100 text-sky-800 dark:bg-sky-900/50 dark:text-sky-200',
        'selesai' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200',
        'dibatalkan' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/50 dark:text-rose-200',
    ];
    $tabs = ['mendatang' => 'Mendatang', 'selesai' => 'Selesai'];
    $userId = auth()->id();
@endphp

<x-filament-panels::page>
    <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
        <x-filament::tabs label="Pelatihan Awal">
            @foreach ($tabs as $key => $label)
                <x-filament::tabs.item
                    :active="$tab === $key"
                    wire:click="setTab('{{ $key }}')"
                    :badge="$key === 'mendatang' ? $this->jumlahMendatang : null"
                >
                    {{ $label }}
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>

        @forelse ($this->kelompok as $tanggal => $items)
            <section aria-labelledby="tanggal-{{ $tanggal }}" class="flex flex-col gap-2" wire:key="tanggal-{{ $tab }}-{{ $tanggal }}">
                <h2 id="tanggal-{{ $tanggal }}" class="text-sm font-semibold text-gray-700 dark:text-gray-200">
                    {{ \Illuminate\Support\Carbon::parse($tanggal)->translatedFormat('l, d M Y') }}
                    @if ($tanggal === today()->toDateString())
                        <span class="ms-1 rounded-full bg-primary-50 px-2 py-0.5 text-xs font-medium text-primary-700 dark:bg-primary-900/40 dark:text-primary-300">Hari ini</span>
                    @elseif ($tab === 'mendatang' && $tanggal < today()->toDateString())
                        <span class="ms-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">Menunggu status</span>
                    @endif
                </h2>

                <ul class="divide-y divide-gray-200 overflow-hidden rounded-xl border border-gray-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-gray-900">
                    @foreach ($items as $kegiatan)
                        <li class="flex flex-col gap-2 p-4" data-testid="baris-pelatihan-awal" wire:key="awal-{{ $kegiatan->id }}">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold text-gray-950 dark:text-white">{{ $kegiatan->sekolah->nama }}</p>
                                    <p class="text-sm text-gray-600 dark:text-gray-300">
                                        {{ $kegiatan->sekolah->cabang?->nama }}
                                        @if ($kegiatan->jumlahHari() === 2)
                                            · 2 hari: {{ $kegiatan->ringkasanJadwal('D, j M') }}
                                        @else
                                            · {{ substr($kegiatan->waktu_mulai, 0, 5) }}–{{ substr($kegiatan->waktu_selesai, 0, 5) }} WIB
                                        @endif
                                        · {{ $kegiatan->metode->nama }}
                                    </p>
                                </div>
                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $statusTone[$kegiatan->status->value] }}">{{ $kegiatan->status->label() }}</span>
                                    @if ($kegiatan->mentor_pelaksana_id === $userId)
                                        <span class="rounded-full bg-primary-50 px-2.5 py-1 text-xs font-medium text-primary-700 dark:bg-primary-900/40 dark:text-primary-300">Anda pelaksana</span>
                                    @endif
                                </div>
                            </div>
                            @can('viewLokasi', $kegiatan)
                                <div class="flex min-w-0 flex-col gap-1 text-sm">
                                    <x-kegiatan-teknis :kegiatan="$kegiatan" />
                                </div>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="rounded-xl border border-dashed border-gray-300 p-4 text-sm text-gray-500 dark:border-white/10 dark:text-gray-400">
                {{ $tab === 'selesai' ? 'Belum ada Pelatihan Awal yang selesai.' : 'Belum ada Pelatihan Awal terjadwal.' }}
            </p>
        @endforelse
    </div>
</x-filament-panels::page>
