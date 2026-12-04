@php
    $plugin = \Saade\FilamentFullCalendar\FilamentFullCalendarPlugin::get();
@endphp

<x-filament-widgets::widget>
    <x-filament::section>
        <div class="kal-filters mb-4" data-testid="kalender-filter">
            {{ $this->filterForm }}
        </div>

        <div class="kal-legend mb-3 flex flex-wrap gap-4 text-xs">
            <span class="inline-flex items-center gap-1"><i class="kal-dot" style="background: {{ \App\Domain\Jadwal\Support\KalenderEvent::WARNA_AWAL }}"></i> Pelatihan Awal</span>
            <span class="inline-flex items-center gap-1"><i class="kal-dot" style="background: {{ \App\Domain\Jadwal\Support\KalenderEvent::WARNA_TL }}"></i> Pelatihan Sekolah Mantap</span>
            <span class="inline-flex items-center gap-1"><i class="kal-dot" style="background: {{ \App\Domain\Jadwal\Support\KalenderEvent::WARNA_BATAL }}"></i> Dibatalkan</span>
        </div>

        {{-- Pelatihan Mantap: the school-name row of a card takes its category colour. --}}
        <div class="kal-legend mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs" data-testid="kalender-legend-kategori">
            @foreach (\App\Domain\Jadwal\Support\KalenderEvent::WARNA_KATEGORI as $kategori => $warna)
                <span class="inline-flex items-center gap-1"><i class="kal-dot" style="background: {{ $warna }}"></i> {{ $kategori }}</span>
            @endforeach
        </div>

        {{-- Narrow screens start on the agenda view (month grids are unreadable at 360px). --}}
        <div
            x-data
            x-init="
                if (window.innerWidth < 640) {
                    let tries = 0
                    const t = setInterval(() => {
                        if (document.querySelector('.filament-fullcalendar .fc') || ++tries > 50) {
                            clearInterval(t)
                            window.dispatchEvent(new CustomEvent('filament-fullcalendar--view', { detail: { view: 'listWeek' } }))
                        }
                    }, 100)
                }
            "
        ></div>

        <div wire:ignore x-load
            x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('filament-fullcalendar-alpine', 'saade/filament-fullcalendar') }}"
            x-ignore x-data="fullcalendar({
                locale: @js($plugin->getLocale()),
                plugins: @js($plugin->getPlugins()),
                schedulerLicenseKey: @js($plugin->getSchedulerLicenseKey()),
                timeZone: @js($plugin->getTimezone()),
                config: @js($this->getConfig()),
                editable: false,
                selectable: false,
                eventClassNames: {!! htmlspecialchars($this->eventClassNames(), ENT_COMPAT) !!},
                eventContent: {!! htmlspecialchars($this->eventContent(), ENT_COMPAT) !!},
                eventDidMount: {!! htmlspecialchars($this->eventDidMount(), ENT_COMPAT) !!},
                eventWillUnmount: {!! htmlspecialchars($this->eventWillUnmount(), ENT_COMPAT) !!},
            })" class="filament-fullcalendar" data-testid="kalender"></div>
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
