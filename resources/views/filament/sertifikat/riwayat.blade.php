@php
    use App\Domain\Sertifikat\Enums\AksiRiwayatSertifikat;
    use App\Domain\Sertifikat\Enums\StatusProsesSertifikat;

    /** @var \App\Domain\Sertifikat\Models\Sertifikat $sertifikat */
    $sertifikat = $getRecord();
    $riwayat = $sertifikat->riwayat()->with('pengguna')->get();
    $nilai = fn (AksiRiwayatSertifikat $aksi, ?string $v) => $aksi === AksiRiwayatSertifikat::Status && $v !== null
        ? (StatusProsesSertifikat::tryFrom($v)?->label() ?? $v)
        : $v;
@endphp

@if ($riwayat->isEmpty())
    <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada aktivitas.</p>
@else
    <ol class="flex flex-col gap-3 text-sm" data-testid="sertifikat-riwayat">
        @foreach ($riwayat as $log)
            <li class="flex flex-col gap-1 border-l-2 border-gray-200 pl-3 dark:border-white/10">
                <div class="flex flex-wrap items-center gap-2">
                    <x-filament::badge :color="$log->aksi->color()">{{ $log->aksi->label() }}</x-filament::badge>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $log->pengguna?->name ?? '-' }}@if ($log->pengguna) ({{ $log->pengguna->role->label() }})@endif · {{ $log->created_at->translatedFormat('d M Y H:i') }}</p>
                @if ($log->sebelum !== null || $log->sesudah !== null)
                    <p class="break-all text-gray-700 dark:text-gray-300">
                        @if ($log->sebelum !== null)
                            <span class="text-gray-500 line-through dark:text-gray-400">{{ $nilai($log->aksi, $log->sebelum) }}</span> →
                        @endif
                        {{ $nilai($log->aksi, $log->sesudah) }}
                    </p>
                @endif
                @if ($log->catatan)
                    <p class="whitespace-pre-line break-words text-gray-700 dark:text-gray-300">{{ $log->catatan }}</p>
                @endif
            </li>
        @endforeach
    </ol>
@endif
