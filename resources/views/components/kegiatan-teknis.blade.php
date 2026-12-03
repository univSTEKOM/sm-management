{{-- Location and links of a session. Show only to users allowed to see activity details. --}}
@props(['kegiatan'])

@php
    $tautan = array_filter([
        'Tautan pertemuan' => $kegiatan->tautan_pertemuan,
        'Link Registrasi' => $kegiatan->tautan_pendaftaran,
        'Link Presensi' => $kegiatan->tautan_presensi,
        'Link Zoom' => $kegiatan->tautan_zoom,
    ]);
@endphp

@if (filled($kegiatan->lokasi))
    <p class="break-words text-gray-600 dark:text-gray-300">{{ $kegiatan->lokasi }}</p>
@endif

@if ($tautan !== [])
    <p class="flex flex-wrap gap-x-4 gap-y-1">
        @foreach ($tautan as $label => $url)
            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="font-medium text-primary-600 underline dark:text-primary-400">{{ $label }}</a>
        @endforeach
    </p>
@endif
