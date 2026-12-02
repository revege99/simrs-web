
<section aria-label="{{ config('simrs.additional_menus.'.$menu.'.label') }}" class="max-w-3xl space-y-2">
    @php($urls = $menu === 'base-url-bridging')
    @php($configured = $this->configuredFields)
    @php($credentials = [
        'consumer_id' => 'Consumer ID',
        'application_code' => 'Kode Aplikasi',
        'secret_key' => 'Secret Key',
        'antrol_user_key' => 'User Key Antrol',
        'pcare_user_key' => 'User Key PCare',
        'username' => 'Username PCare',
        'password' => 'Password PCare',
    ])
    <details @if ($urls) open @endif wire:ignore.self class="visit-list-panel block"
        x-data x-on:bridging-credentials-selected.window="$el.open = true"
        x-on:toggle.self="if (!$el.open && $wire.credentialsVisible) $wire.closeCredentials()">
        <summary class="group flex min-h-11 cursor-pointer list-none items-center gap-2 border-b border-workspace-line bg-workspace-stripe px-4 py-2.5 text-workspace-heading focus-visible:outline-2 focus-visible:outline-teal-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 [&::-webkit-details-marker]:hidden">
            <flux:icon :name="$urls ? 'link' : 'key'" class="size-4 text-teal-700 dark:text-teal-300" />
            <h1 class="text-section-title font-semibold">{{ $urls ? 'Base URL Bridging' : 'Kredensial Bridging' }}</h1>
            <flux:icon.chevron-down class="ms-auto size-4 group-open:rotate-180" />
        </summary>
        @if ($urls || $credentialsVisible)
        <form wire:submit="save" class="compact-form space-y-3 p-4">
            @if ($urls)
                <flux:input type="url" label="Base URL PCare" placeholder="https://…" wire:model="settings.pcare_url" maxlength="500" />
                <flux:input type="url" label="Base URL Antrol" placeholder="https://…" wire:model="settings.antrol_url" maxlength="500" />
            @else
                @if ($editingCredentials)
                    <p class="text-xs text-workspace-secondary dark:text-zinc-300">Masukkan nilai asli dari BPJS. Kolom kosong mempertahankan nilai yang sudah tersimpan.</p>
                @endif
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($credentials as $key => $label)
                        <flux:input type="text" :label="$label" :class="$key === 'secret_key' ? 'sm:col-span-2' : null"
                            id="bridging-{{ $key }}"
                            :readonly="! $editingCredentials" autocomplete="off" spellcheck="false"
                            wire:model="settings.{{ $key }}" maxlength="500" />
                    @endforeach
                </div>
            @endif
            <flux:error name="settings" />
            <div class="flex justify-end gap-2 border-t border-workspace-line pt-3 dark:border-zinc-700">
                @if ($editingCredentials)
                    <flux:button type="button" size="sm" wire:click="cancelCredentialEdit" class="enabled:cursor-pointer">Batal</flux:button>
                @endif
                @if ($urls || $editingCredentials)
                    <flux:button type="submit" size="sm" variant="primary" icon="check" class="enabled:cursor-pointer">Simpan</flux:button>
                @else
                    <flux:button type="button" size="sm" icon="pencil-square" wire:click="editCredentials" class="enabled:cursor-pointer">Edit</flux:button>
                @endif
            </div>
        </form>
        @else
            <p class="p-4 text-xs text-workspace-secondary dark:text-zinc-300">Pilih baris Konfigurasi BPJS untuk membuka isian.</p>
        @endif
    </details>
    @unless ($urls)
        <section aria-label="Daftar Kredensial Bridging" class="visit-list-panel">
            <flux:table class="compact-table striped-table table-auto!">
                <flux:table.columns>
                    <flux:table.column>Kredensial</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    <flux:table.column>Terakhir Diperbarui</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                        <flux:table.row wire:key="bridging-credentials" wire:click="selectCredentials"
                            class="cursor-pointer hover:bg-teal-50! focus-within:bg-teal-50! dark:hover:bg-teal-950! dark:focus-within:bg-teal-950!">
                            <flux:table.cell>
                                <button type="button" class="cursor-pointer rounded text-start font-semibold focus-visible:outline-2 focus-visible:outline-teal-600">Konfigurasi BPJS</button>
                            </flux:table.cell>
                            <flux:table.cell>{{ count($configured) }} dari {{ count($credentials) }} kolom terisi</flux:table.cell>
                            <flux:table.cell>{{ $configured === [] ? '—' : max($configured) }}</flux:table.cell>
                        </flux:table.row>
                </flux:table.rows>
            </flux:table>
        </section>
    @endunless
</section>
