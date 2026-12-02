
<section aria-labelledby="pcare-doctor-heading" class="visit-list-panel"
    x-data="{ search: '' }">
    <div class="visit-list-toolbar">
        <h1 id="pcare-doctor-heading" class="text-section-title font-semibold text-workspace-heading dark:text-zinc-100">Referensi Dokter PCare</h1>
        <div class="compact-form flex flex-wrap items-center gap-2">
            <flux:input type="search" aria-label="Cari dokter PCare" placeholder="Cari kode atau nama dokter" x-model="search" class="w-52!" />
            <flux:button type="button" size="xs" icon="arrow-path" variant="primary" wire:click="loadDoctors"
                class="text-compact-table! enabled:cursor-pointer">Ambil Data</flux:button>
        </div>
    </div>
    <flux:error name="pcare" class="px-3 pb-2" />
    @if ($doctors === null || $doctors === [])
        <p role="status" class="p-3 text-compact-table">{{ $doctors === null ? 'Klik Ambil Data untuk memuat referensi dari PCare.' : 'Belum ada dokter dalam respons PCare.' }}</p>
    @else
        <flux:table class="compact-table striped-table table-auto! [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
            <flux:table.columns>
                <flux:table.column>Kode Dokter</flux:table.column>
                <flux:table.column>Nama Dokter</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($doctors as $doctor)
                    <flux:table.row wire:key="pcare-doctor-{{ $loop->index }}"
                        x-show="@js(mb_strtolower($doctor['code'].' '.$doctor['name'])).includes(search.trim().toLowerCase())">
                        <flux:table.cell>{{ $doctor['code'] }}</flux:table.cell>
                        <flux:table.cell>{{ $doctor['name'] }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</section>
