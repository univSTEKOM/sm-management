@php
    /** @var list<string> $aksi  page action names (ProgramMantapDetailActions) */
    $livewire = $getLivewire();
    $tombol = collect($aksi ?? [])
        ->map(fn (string $nama) => $livewire->getAction($nama, isMounting: false))
        ->filter(fn ($action) => $action !== null && $action->isVisible());
@endphp

@if ($tombol->isNotEmpty())
    <div class="flex flex-wrap items-center gap-2">
        @foreach ($tombol as $action)
            {{ $action }}
        @endforeach
    </div>
@endif
