<section class="visit-list-panel max-w-3xl">
    <div class="visit-list-toolbar">
        <h1 class="text-section-title font-semibold text-workspace-heading dark:text-zinc-100">Pengaturan Kios</h1>
    </div>
    <form wire:submit="save" class="compact-form space-y-4 p-4">
        <fieldset class="grid gap-3 sm:grid-cols-2">
            <legend class="mb-3 text-section-title font-semibold">Format Nomor Rekam Medis</legend>
            <flux:input label="Jumlah digit" type="number" min="1" max="15" wire:model="digits" />
            <flux:switch label="Gunakan pemisah" wire:model.live="separated" />
            @if ($separated)
                <flux:select label="Karakter pemisah" wire:model="separator">
                    <flux:select.option value="-">Tanda hubung (-)</flux:select.option>
                    <flux:select.option value=".">Titik (.)</flux:select.option>
                    <flux:select.option value="/">Garis miring (/)</flux:select.option>
                </flux:select>
                <flux:input label="Kelompok digit" wire:model="groups" placeholder="2-2-2"
                    description="Untuk enam digit, 2-2-2 menghasilkan format 00-00-01." />
            @endif
        </fieldset>
        <div class="flex justify-end border-t border-workspace-line pt-3">
            <flux:button type="submit" variant="primary" size="sm" icon="check" class="enabled:cursor-pointer">Simpan</flux:button>
        </div>
    </form>
</section>