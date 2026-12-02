<section class="visit-list-panel" aria-labelledby="pcare-subspecialist-heading" x-data="{ search: '' }">
    <div class="visit-list-toolbar">
        <h1 id="pcare-subspecialist-heading" class="text-section-title font-semibold text-workspace-heading dark:text-zinc-100">Referensi Subspesialis PCare</h1>
        <form wire:submit="loadSubspecialists" class="compact-form flex flex-wrap items-center gap-x-4 gap-y-2">
            <div class="flex items-center gap-2">
                <label for="pcare-subspecialist-search">Kode/Nama</label>
                <flux:input id="pcare-subspecialist-search" type="search" x-model="search" class="w-40!" />
                <flux:button type="submit" size="xs" icon="check" aria-label="Cari data subspesialis"
                    title="Cari data subspesialis" class="text-emerald-700! dark:text-emerald-300! enabled:cursor-pointer" />
            </div>
            <div class="flex items-center gap-2">
                <label for="pcare-specialist-code">Spesialis</label>
                <flux:input id="pcare-specialist-code" aria-label="Kode spesialis" :value="$specialist['code'] ?? ''" readonly class="w-16!" />
                <flux:input aria-label="Nama spesialis" :value="$specialist['name'] ?? ''" readonly class="w-36!" />
                <flux:button type="button" size="xs" icon="paper-clip" aria-label="Pilih spesialis"
                    title="Pilih spesialis" wire:click="openSpecialists" class="enabled:cursor-pointer" />
            </div>
        </form>
    </div>

    <flux:error name="pcare" class="px-3 pb-2" />
    @if ($subspecialists)
        <flux:table class="compact-table striped-table table-auto! [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
            <flux:table.columns>
                <flux:table.column>Kode Subspesialis</flux:table.column>
                <flux:table.column>Nama Subspesialis</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($subspecialists as $row)
                    <flux:table.row wire:key="pcare-subspecialist-{{ $loop->index }}"
                        x-show="@js(mb_strtolower($row['code'].' '.$row['name'])).includes(search.trim().toLowerCase())">
                        <flux:table.cell>{{ $row['code'] }}</flux:table.cell>
                        <flux:table.cell>{{ $row['name'] }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @else
        <p role="status" class="p-3 text-compact-table">
            {{ $subspecialists === null ? 'Pilih spesialis, lalu tekan centang hijau untuk mengambil data.' : 'Belum ada subspesialis untuk spesialis ini.' }}
        </p>
    @endif

    <flux:modal wire:model.self="showSpecialists" class="w-full max-w-lg">
        <div class="space-y-3" x-data="{ specialistSearch: '' }">
            <flux:heading size="lg">Pilih Spesialis PCare</flux:heading>
            <flux:input type="search" x-model="specialistSearch" aria-label="Cari spesialis PCare"
                placeholder="Cari kode atau nama spesialis" />
            <flux:error name="specialists" />
            <div class="max-h-[55dvh] overflow-auto">
                <flux:table class="compact-table striped-table table-auto!">
                    <flux:table.columns>
                        <flux:table.column>Kode Spesialis</flux:table.column>
                        <flux:table.column>Nama Spesialis</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($specialists as $index => $row)
                            <flux:table.row wire:key="pcare-specialist-{{ $index }}"
                                x-show="@js(mb_strtolower($row['code'].' '.$row['name'])).includes(specialistSearch.trim().toLowerCase())">
                                <flux:table.cell>{{ $row['code'] }}</flux:table.cell>
                                <flux:table.cell>
                                    <button type="button" wire:click="selectSpecialist({{ $index }})"
                                        class="w-full cursor-pointer py-1 text-left font-semibold text-teal-800 hover:underline dark:text-teal-300">
                                        {{ $row['name'] }}
                                    </button>
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="2">Belum ada data spesialis.</flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </div>
        </div>
    </flux:modal>
</section>
