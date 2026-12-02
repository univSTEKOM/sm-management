@php
    /** @var \App\Domain\Program\Models\ProgramMantap $program */
    $program = $getRecord();
    $aktivitas = $program->aktivitasMentor()->with('penulis')->get();
@endphp

@if ($aktivitas->isEmpty())
    <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada aktivitas yang dicatat.</p>
@else
    <ol class="flex flex-col gap-3 text-sm" data-testid="program-aktivitas">
        @foreach ($aktivitas as $log)
            <li class="flex flex-col gap-1 border-l-2 border-gray-200 pl-3 dark:border-white/10">
                <span class="font-semibold text-gray-950 dark:text-white">{{ $log->aktivitas->label() }}</span>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    {{ $log->tanggal_aktivitas->translatedFormat('d M Y') }} · dicatat {{ $log->penulis?->name ?? '-' }} pada {{ $log->created_at->translatedFormat('d M Y H:i') }}
                </p>
                @if ($log->catatan)
                    <p class="whitespace-pre-line break-words text-gray-700 dark:text-gray-300">{{ $log->catatan }}</p>
                @endif
            </li>
        @endforeach
    </ol>
@endif
