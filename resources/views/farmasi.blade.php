<x-layouts::app title="Farmasi">
    <div class="flex h-[calc(100dvh-4rem)] min-w-0 flex-col gap-2 overflow-hidden px-[13px] pt-2 sm:px-[21px] md:flex-row print:h-auto print:overflow-visible">
        <aside class="shrink-0 overflow-x-auto rounded-[10px] border border-workspace-line bg-white p-2 md:w-44 dark:border-zinc-800 dark:bg-zinc-900 print:hidden">
            <nav aria-label="Menu Farmasi" class="flex w-max min-w-full gap-1 md:w-full md:flex-col">
                <div role="group" aria-labelledby="doctor-prescriptions-menu">
                    <div id="doctor-prescriptions-menu" class="flex items-center gap-2 px-2.5 py-2 text-xs font-semibold text-slate-700 dark:text-zinc-300">
                        <flux:icon name="clipboard-document-list" class="size-4 shrink-0" />
                        Daftar Resep Dokter
                    </div>
                    <div class="ms-4 flex gap-1 border-s border-workspace-line ps-1 md:flex-col dark:border-zinc-800">
                        @foreach (['farmasi.index' => ['Rawat Jalan', 'user-group'], 'farmasi.rawat-inap' => ['Rawat Inap', 'building-office-2']] as $route => [$label, $icon])
                            <a href="{{ route($route) }}" @if ($section === 'daftar' && $careType === ($route === 'farmasi.index' ? 'ralan' : 'ranap')) aria-current="{{ isset($recipe) ? 'location' : 'page' }}" @endif
                                class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-2 text-xs font-[550] text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-blue-500 aria-[current=page]:workspace-active aria-[current=location]:workspace-active dark:text-zinc-300 dark:hover:bg-zinc-800">
                                <flux:icon :name="$icon" class="size-4 shrink-0" />
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>
                </div>
                <a href="{{ route('farmasi.nomor-resep') }}" @if ($section === 'nomor') aria-current="page" @endif
                    class="flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-2 text-xs font-[550] text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-blue-500 aria-[current=page]:workspace-active aria-[current=location]:workspace-active dark:text-zinc-300 dark:hover:bg-zinc-800">
                    <flux:icon name="hashtag" class="size-4 shrink-0" />
                    No. Resep
                </a>
            </nav>
        </aside>

        @isset($recipe)
            <livewire:farmasi.validation :recipe-number="$recipe" :care-type="$careType" />
        @else
            <livewire:farmasi.prescriptions :section="$section" :care-type="$careType ?? 'ralan'" />
        @endisset
    </div>
</x-layouts::app>
