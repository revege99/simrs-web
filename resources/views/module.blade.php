<x-layouts::app :title="$module['label']">
    @php($usesScrollableVisitList = request()->routeIs('registrasi.index', 'rawat-jalan.index', 'kunjungan-online.index', 'pcare.waiting-time', 'pcare.service-time'))
    <div @class([
        'flex h-[calc(100dvh-4rem)] flex-col gap-2 overflow-hidden pt-2' => $usesScrollableVisitList,
        'px-[13px] sm:px-[21px]' => request()->routeIs('rawat-jalan.index', 'kunjungan-online.index', 'pcare.waiting-time', 'pcare.service-time'),
        'mx-auto max-w-[100rem] space-y-2 px-4 py-2 sm:px-8' => ! $usesScrollableVisitList,
    ])>
        <h1 class="sr-only">{{ $module['label'] }}</h1>

        @if (request()->routeIs('registrasi.index'))
            <livewire:registrasi.workspace />
        @elseif (request()->routeIs('rawat-jalan.index', 'kunjungan-online.index'))
            <livewire:rawat-jalan.queue :online="request()->routeIs('kunjungan-online.index')" />
        @elseif (request()->routeIs('pcare.waiting-time', 'pcare.service-time'))
            <livewire:menu.waktu-tunggu-pcare :service-time="request()->routeIs('pcare.service-time')" />
        @else
            <flux:card class="space-y-2">
                <flux:heading level="2" size="lg">Halaman awal</flux:heading>
                <flux:text>Fitur operasional halaman ini dijadwalkan untuk tahap berikutnya.</flux:text>
            </flux:card>
        @endif
    </div>
</x-layouts::app>
