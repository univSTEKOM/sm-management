@php
    /** @var \App\Domain\Sertifikat\Models\Sertifikat $sertifikat */
    $sertifikat = $getRecord();
    $acuan = $sertifikat->kegiatanAcuan;
    $sesi = $sertifikat->program_id !== null
        ? $sertifikat->program?->kegiatan()->with('metode')->get() ?? collect()
        : collect([$acuan])->filter();
@endphp

<div class="overflow-x-auto" data-testid="sertifikat-jadwal">
    <table class="w-full min-w-[32rem] text-left text-sm">
        <thead class="text-xs text-gray-500 dark:text-gray-400">
            <tr>
                <th class="py-1 pe-3 font-medium">Sesi</th>
                <th class="py-1 pe-3 font-medium">Tanggal</th>
                <th class="py-1 pe-3 font-medium">Waktu</th>
                <th class="py-1 pe-3 font-medium">Metode</th>
                <th class="py-1 font-medium">Status pelaksanaan</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
            @foreach ($sesi as $kegiatan)
                <tr @class(['font-semibold' => $kegiatan->id === $acuan?->id])>
                    <td class="py-1.5 pe-3 text-gray-950 dark:text-white">
                        {{ $kegiatan->nama_sesi }}
                        @if ($sertifikat->program_id !== null && $kegiatan->id === $acuan?->id)
                            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">(sesi terakhir)</span>
                        @endif
                    </td>
                    <td class="py-1.5 pe-3">
                        @foreach ($kegiatan->hari() as $hari)
                            <div>{{ $hari['tanggal']->translatedFormat('d M Y') }}</div>
                        @endforeach
                    </td>
                    <td class="py-1.5 pe-3">
                        @foreach ($kegiatan->hari() as $hari)
                            <div>{{ $hari['mulai'] }}–{{ $hari['selesai'] }}</div>
                        @endforeach
                    </td>
                    <td class="py-1.5 pe-3">{{ $kegiatan->metode?->nama ?? '-' }}</td>
                    <td class="py-1.5">
                        <x-filament::badge :color="$kegiatan->status->color()">{{ $kegiatan->status->label() }}</x-filament::badge>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
