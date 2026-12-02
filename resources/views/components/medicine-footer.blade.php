@props(['form' => null, 'refreshAction' => 'refreshMedicines', 'refreshLabel' => 'Segarkan katalog barang', 'label' => 'Tindakan barang'])

<footer aria-label="{{ $label }}" {{ $attributes->class('compact-form flex shrink-0 flex-wrap items-center gap-x-2 gap-y-1 border-t border-workspace-line bg-white px-3 py-2 sm:px-5 dark:border-zinc-700 dark:bg-zinc-900') }}>
    {{ $search }}
    <flux:button type="button" size="xs" icon="check" :aria-label="$refreshLabel" :title="$refreshLabel"
        class="enabled:cursor-pointer" :wire:click="$refreshAction" wire:loading.attr="disabled" :wire:target="$refreshAction" />
    <div class="ms-2 flex items-center gap-2 sm:ms-4">
        @isset($actions)
            {{ $actions }}
        @else
            <flux:button :type="$form ? 'submit' : 'button'" :form="$form" size="xs" variant="primary" class="text-compact-table!" disabled>Simpan</flux:button>
            <flux:button type="button" size="xs" class="text-compact-table!" disabled>Ganti</flux:button>
        @endisset
        <flux:button :href="route('dashboard')" size="xs" class="cursor-pointer text-compact-table!">Keluar</flux:button>
    </div>
</footer>
