<x-layouts::app title="Menu SIMRS">
    <div class="relative isolate min-h-[calc(100dvh-4rem)] px-3 py-2 sm:px-8">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 bg-cover bg-center opacity-35"
            style="background-image: url('{{ request()->getBaseUrl() }}{{ route('dashboard.wallpaper', absolute: false) }}')"></div>
        <livewire:menu.directory />
    </div>
</x-layouts::app>
