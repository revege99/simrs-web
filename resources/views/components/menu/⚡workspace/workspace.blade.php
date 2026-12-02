
<section aria-labelledby="additional-menu-title" @class(['flex min-h-0 flex-1 flex-col' => $menu === 'obat-alkes-bhp', 'visit-list-panel' => $menu !== 'obat-alkes-bhp'])>
    @php($definition = config('simrs.additional_menus.'.$menu))
    @if ($definition['placeholder'] ?? false)
        <h1 id="additional-menu-title" class="px-4 pt-3 text-section-title font-semibold text-workspace-heading dark:text-zinc-100">{{ $definition['label'] }}</h1>
        <p class="px-4 py-3 text-xs text-workspace-secondary dark:text-zinc-300">Halaman ini belum memiliki data.</p>
    @elseif ($menu === 'obat-alkes-bhp')
        <div class="mx-3 flex min-h-0 flex-1 flex-col gap-2 bg-workspace sm:mx-5 dark:bg-zinc-950">
            @include('menu.medicine-form')
            <section aria-labelledby="medicine-list-title" class="visit-list-panel">
                <h2 id="medicine-list-title" class="sr-only">Daftar Obat, Alkes, dan BHP</h2>
                @include('menu.list', ['titleId' => 'medicine-list-title'])
            </section>
        </div>
        <x-medicine-footer form="medicine-master-form">
            <x-slot:search>
                <flux:input type="search" placeholder="Cari kode atau nama barang" aria-label="Cari barang" maxlength="100"
                    class="w-48 min-w-0 max-w-full sm:w-72 [&_input]:h-6!" wire:model.live.debounce.300ms="search" />
            </x-slot:search>
            <x-slot:actions>
                <flux:button type="submit" form="medicine-master-form" size="xs" variant="primary"
                    wire:loading.attr="disabled" wire:target="submitMedicine,replaceMedicine"
                    class="text-compact-table! enabled:cursor-pointer">Simpan</flux:button>
                <flux:button type="submit" form="medicine-master-form" value="replace" size="xs"
                    :disabled="$selectedMedicineCode === null" wire:loading.attr="disabled" wire:target="submitMedicine,replaceMedicine"
                    class="text-compact-table! enabled:cursor-pointer">Ganti</flux:button>
            </x-slot:actions>
        </x-medicine-footer>
        <flux:modal name="confirm-medicine-replace" wire:close="cancelMedicineReplace" aria-labelledby="medicine-replace-title" class="w-full max-w-md!">
            @if ($pendingMedicine !== null)
                <x-action-confirmation heading-id="medicine-replace-title" heading="Konfirmasi perubahan barang"
                    confirm-label="Ya, ganti" confirm-action="replaceMedicine">
                    Simpan perubahan untuk <strong>{{ $pendingMedicine['kode_brng'] }} · {{ $pendingMedicine['nama_brng'] }}</strong>?
                </x-action-confirmation>
            @endif
        </flux:modal>
    @else
        <details open wire:ignore.self>
            <summary class="group flex cursor-pointer list-none items-center gap-2 border-b border-workspace-line bg-workspace-stripe px-3 py-2 text-workspace-heading focus-visible:outline-2 focus-visible:outline-teal-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 [&::-webkit-details-marker]:hidden">
                <flux:icon :name="$definition['icon']" class="size-4 text-teal-700 dark:text-teal-300" />
                <h1 id="additional-menu-title" class="text-section-title font-semibold">{{ $definition['label'] }}</h1>
                <flux:icon.chevron-down class="ms-auto size-4 group-open:rotate-180" />
            </summary>
            @include('menu.list', ['titleId' => 'additional-menu-title'])
        </details>
    @endif
</section>
