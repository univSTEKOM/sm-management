@php
    use App\Filament\Mentor\Resources\ProgramMantaps\ProgramMantapResource;
    use App\Filament\Mentor\Resources\Sekolahs\SekolahResource;

    $tindakan = $this->perluTindakan;
    $jumlahTindakan = $tindakan['sesi']->count() + $tindakan['koordinasi']->count();
    $agenda = $this->agenda;
    $riwayat = $this->riwayat;

    $jam = fn ($k) => str_replace(':', '.', substr($k->waktu_mulai, 0, 5)).'–'.str_replace(':', '.', substr($k->waktu_selesai, 0, 5)).' WIB';
    $hari = fn ($tanggal) => $tanggal->isToday() ? 'Hari ini' : ($tanggal->isTomorrow() ? 'Besok' : $tanggal->translatedFormat('l, j F'));
    $namaSesi = fn ($k) => filled($k->nama_sesi) ? $k->nama_sesi : 'Sesi '.$k->urutan;
@endphp

<x-filament-panels::page>
    <div class="mx-auto flex w-full max-w-3xl flex-col gap-8">

        {{-- 1. Perlu Tindakan: only what the mentor must do now; compact when empty. --}}
        <section aria-labelledby="judul-tindakan" class="flex flex-col gap-2" data-testid="perlu-tindakan">
            <h2 id="judul-tindakan" class="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                Perlu Tindakan
                @if ($jumlahTindakan > 0)
                    <x-filament::badge color="warning" size="sm">{{ $jumlahTindakan }}</x-filament::badge>
                @endif
            </h2>

            @if ($jumlahTindakan === 0)
                <p class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-m-check-circle" class="size-5 text-success-500" />
                    Tidak ada kegiatan yang membutuhkan tindakan saat ini.
                </p>
            @else
                <ul class="divide-y divide-gray-200 overflow-hidden rounded-xl border border-warning-300 bg-white dark:divide-white/10 dark:border-warning-500/40 dark:bg-gray-900">
                    @foreach ($tindakan['sesi'] as $kegiatan)
                        <li wire:key="tindakan-sesi-{{ $kegiatan->id }}" data-testid="tindakan-sesi" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="font-medium text-gray-950 dark:text-white">{{ $kegiatan->sekolah->nama }} · {{ $namaSesi($kegiatan) }}</p>
                                <p class="text-sm text-gray-600 dark:text-gray-300">
                                    {{ $kegiatan->program?->kategori->nama ?? 'Rangkaian Tindak Lanjut' }}
                                    · {{ $kegiatan->tanggal->translatedFormat('l, j F') }}, {{ $jam($kegiatan) }}
                                </p>
                                <p class="text-xs text-warning-700 dark:text-warning-400">
                                    Tanggal sudah lewat, status masih {{ $kegiatan->status->label() }}. Perbarui status sesi ini.
                                </p>
                            </div>
                            <div class="shrink-0 [&_.fi-btn]:min-h-11 [&_.fi-btn]:w-full sm:[&_.fi-btn]:w-auto">
                                {{ ($this->reportAction)(['kegiatan' => $kegiatan->id]) }}
                            </div>
                        </li>
                    @endforeach

                    @foreach ($tindakan['koordinasi'] as $program)
                        <li wire:key="tindakan-koordinasi-{{ $program->id }}" data-testid="tindakan-koordinasi" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0">
                                <p class="font-medium text-gray-950 dark:text-white">{{ $program->sekolah->nama }}</p>
                                <p class="text-sm text-gray-600 dark:text-gray-300">Program Sekolah Mantap · {{ $program->kategori->nama }}</p>
                                <p class="text-xs text-warning-700 dark:text-warning-400">
                                    {{ $program->hasil_koordinasi === null ? 'Koordinasikan dengan sekolah lalu laporkan hasilnya.' : 'Hasil terakhir: '.$program->hasil_koordinasi->label().'. Perbarui setelah ada kepastian.' }}
                                </p>
                            </div>
                            <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-m-arrow-right" icon-position="after"
                                :href="ProgramMantapResource::getUrl('view', ['record' => $program])" class="min-h-11 shrink-0 justify-center">
                                Buka Program
                            </x-filament::button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- 2. Agenda: main focus. One entry per programme; initial training on its own. --}}
        <section aria-labelledby="judul-agenda" class="flex flex-col gap-3" data-testid="agenda">
            <h2 id="judul-agenda" class="text-lg font-semibold text-gray-950 dark:text-white">Agenda Hari Ini &amp; Mendatang</h2>

            @forelse ($agenda as $item)
                @if ($item->kelompok !== null)
                    @php
                        /** @var \App\Filament\Mentor\Support\KelompokSesi $g */
                        $g = $item->kelompok;
                        $berikutnya = $g->berikutnya();
                        $selesai = $g->jumlahSelesai();
                        $total = $g->jumlahTotal();
                    @endphp
                    <article wire:key="agenda-{{ $g->key }}" data-testid="agenda-program" x-data="{ buka: false }"
                        class="rounded-xl border border-gray-200 bg-white shadow-xs dark:border-white/10 dark:bg-gray-900">
                        <div class="flex flex-col gap-3 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-base font-semibold text-gray-950 dark:text-white">{{ $g->sekolah->nama }}</p>
                                    <p class="text-sm text-gray-600 dark:text-gray-300">{{ $g->judul() }}</p>
                                </div>
                                <x-filament::badge :color="$g->statusColor()" class="shrink-0">{{ $g->statusLabel() }}</x-filament::badge>
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-sm text-gray-700 dark:text-gray-300">
                                    <span><span class="font-semibold text-gray-950 dark:text-white">{{ $selesai }} dari {{ $total }}</span> sesi selesai</span>
                                    <span>{{ $g->rentangTanggal() }}</span>
                                </div>
                                <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $selesai }}">
                                    <div class="h-full rounded-full bg-success-500" style="width: {{ $total > 0 ? round($selesai / $total * 100) : 0 }}%"></div>
                                </div>
                            </div>

                            @if ($berikutnya)
                                <div class="rounded-lg bg-gray-50 px-3 py-2 text-sm dark:bg-white/5" data-testid="sesi-berikutnya">
                                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Sesi berikutnya</p>
                                    <p class="font-medium text-gray-950 dark:text-white">
                                        {{ $namaSesi($berikutnya) }} · {{ $hari($berikutnya->tanggal) }} · {{ $jam($berikutnya) }}
                                    </p>
                                    <p class="text-xs text-gray-600 dark:text-gray-300">{{ $berikutnya->metode->nama }}@if ($berikutnya->status !== \App\Domain\Shared\Enums\StatusKegiatan::BelumDimulai) · {{ $berikutnya->status->label() }}@endif</p>
                                </div>
                            @else
                                <p class="rounded-lg bg-warning-50 px-3 py-2 text-sm text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">
                                    Belum ada sesi mendatang. Perbarui status sesi yang tanggalnya sudah lewat.
                                </p>
                            @endif

                            <button type="button" x-on:click="buka = ! buka" x-bind:aria-expanded="buka.toString()" aria-controls="sesi-{{ $g->key }}"
                                class="flex min-h-11 items-center justify-between gap-2 rounded-lg px-1 text-sm font-medium text-primary-600 hover:text-primary-500 dark:text-primary-400">
                                <span x-text="buka ? 'Sembunyikan Sesi' : 'Lihat Seluruh Sesi ({{ $g->sesi->count() }})'">Lihat Seluruh Sesi ({{ $g->sesi->count() }})</span>
                                <x-filament::icon icon="heroicon-m-chevron-down" class="size-5 transition" x-bind:class="buka && 'rotate-180'" />
                            </button>
                        </div>

                        <ol id="sesi-{{ $g->key }}" x-show="buka" x-collapse x-cloak data-testid="daftar-sesi"
                            class="divide-y divide-gray-200 border-t border-gray-200 dark:divide-white/10 dark:border-white/10">
                            @foreach ($g->sesi as $sesi)
                                <li wire:key="sesi-{{ $sesi->id }}" class="flex flex-col gap-2 px-4 py-3 text-sm sm:flex-row sm:items-start sm:justify-between">
                                    <div class="flex min-w-0 gap-3">
                                        <span class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-white/10 dark:text-gray-300">{{ $sesi->urutan }}</span>
                                        <div class="min-w-0">
                                            <p class="font-medium text-gray-950 dark:text-white">{{ $namaSesi($sesi) }}</p>
                                            <p class="text-gray-600 dark:text-gray-300">{{ $sesi->tanggal->translatedFormat('l, j F Y') }} · {{ $jam($sesi) }} · {{ $sesi->metode->nama }}</p>
                                            @can('viewLokasi', $sesi)
                                                <div class="mt-1 flex flex-col gap-1 text-sm">
                                                    <x-kegiatan-teknis :kegiatan="$sesi" />
                                                </div>
                                            @endcan
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 flex-wrap items-center gap-2 pl-9 sm:pl-0">
                                        <x-filament::badge :color="$sesi->status->color()">{{ $sesi->status->label() }}</x-filament::badge>
                                        @if ($sesi->status->isOpen())
                                            @can('report', $sesi)
                                                <div class="[&_.fi-btn]:min-h-11">
                                                    {{ ($this->reportAction)(['kegiatan' => $sesi->id]) }}
                                                </div>
                                            @endcan
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </article>
                @else
                    @php($kegiatan = $item->kegiatan)
                    <article wire:key="agenda-awal-{{ $kegiatan->id }}" data-testid="agenda-awal"
                        class="flex flex-col gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-white/10 dark:bg-gray-900">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-base font-semibold text-gray-950 dark:text-white">{{ $kegiatan->sekolah->nama }}</p>
                                <p class="text-sm text-gray-600 dark:text-gray-300">Pelatihan Awal · semua kelas · {{ $kegiatan->jumlahHari() }} hari</p>
                            </div>
                            <x-filament::badge :color="$kegiatan->status->color()" class="shrink-0">{{ $kegiatan->status->label() }}</x-filament::badge>
                        </div>
                        <div class="rounded-lg bg-gray-50 px-3 py-2 text-sm dark:bg-white/5">
                            @foreach ($kegiatan->hari() as $i => $h)
                                <p class="font-medium text-gray-950 dark:text-white">
                                    @if ($kegiatan->jumlahHari() === 2)<span class="text-xs font-normal text-gray-500 dark:text-gray-400">Hari ke-{{ $i + 1 }}:</span> @endif
                                    {{ $hari($h['tanggal']) }} · {{ $h['mulai'] }}–{{ $h['selesai'] }} WIB
                                </p>
                            @endforeach
                            <p class="text-xs text-gray-600 dark:text-gray-300">{{ $kegiatan->tanggal->translatedFormat('d F Y') }}@if ($kegiatan->tanggal_hari2) – {{ $kegiatan->tanggal_hari2->translatedFormat('d F Y') }}@endif · {{ $kegiatan->metode->nama }}</p>
                            @can('viewLokasi', $kegiatan)
                                <div class="mt-1 flex flex-col gap-1">
                                    <x-kegiatan-teknis :kegiatan="$kegiatan" />
                                </div>
                            @endcan
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $kegiatan->sekolah->cabang?->nama }} · status diatur Admin Pusat</p>
                    </article>
                @endif
            @empty
                <p class="rounded-xl border border-dashed border-gray-300 p-4 text-sm text-gray-500 dark:border-white/10 dark:text-gray-400">Belum ada kegiatan terjadwal.</p>
            @endforelse
        </section>

        {{-- 3. Riwayat: compact list, one row per programme or initial training. --}}
        <section aria-labelledby="judul-riwayat" class="flex flex-col gap-2" data-testid="riwayat">
            <h2 id="judul-riwayat" class="text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Riwayat Kegiatan</h2>

            @if ($riwayat->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada kegiatan yang selesai.</p>
            @else
                <ul class="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white dark:divide-white/10 dark:border-white/10 dark:bg-gray-900">
                    @foreach ($riwayat as $item)
                        @if ($item->kelompok !== null)
                            @php($g = $item->kelompok)
                            <li wire:key="riwayat-{{ $g->key }}" data-testid="riwayat-item" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-gray-950 dark:text-white">{{ $g->sekolah->nama }}</p>
                                    <p class="truncate text-gray-600 dark:text-gray-300">{{ $g->judul() }} · {{ $g->jumlahSelesai() }} sesi · {{ $g->rentangTanggal() }}</p>
                                </div>
                                <div class="flex shrink-0 items-center gap-3">
                                    <x-filament::badge :color="$g->statusColor()">{{ $g->statusLabel() }}</x-filament::badge>
                                    <x-filament::link :href="$g->program ? ProgramMantapResource::getUrl('view', ['record' => $g->program]) : SekolahResource::getUrl('view', ['record' => $g->sekolah])" size="sm">Detail</x-filament::link>
                                </div>
                            </li>
                        @else
                            @php($kegiatan = $item->kegiatan)
                            <li wire:key="riwayat-awal-{{ $kegiatan->id }}" data-testid="riwayat-item" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-gray-950 dark:text-white">{{ $kegiatan->sekolah->nama }}</p>
                                    <p class="truncate text-gray-600 dark:text-gray-300">Pelatihan Awal · {{ $kegiatan->tanggal->translatedFormat('d F Y') }}</p>
                                </div>
                                <div class="flex shrink-0 items-center gap-3">
                                    <x-filament::badge :color="$kegiatan->status->color()">{{ $kegiatan->status->label() }}</x-filament::badge>
                                    <x-filament::link :href="SekolahResource::getUrl('view', ['record' => $kegiatan->sekolah])" size="sm">Detail</x-filament::link>
                                </div>
                            </li>
                        @endif
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-filament-panels::page>
