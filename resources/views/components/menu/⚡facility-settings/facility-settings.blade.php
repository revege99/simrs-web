
<section class="space-y-2">
    <details wire:ignore.self x-data x-on:facility-setting-selected.window="$el.open = true"
        class="rounded-[10px] border border-workspace-line bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <summary class="group flex min-h-11 cursor-pointer list-none items-center gap-2 px-4 py-2.5 text-workspace-heading hover:bg-workspace-stripe focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-zinc-100 dark:hover:bg-zinc-800 [&::-webkit-details-marker]:hidden">
            <flux:icon.cog-6-tooth class="size-4 text-teal-700 dark:text-teal-300" />
            <h1 class="text-section-title font-semibold">Form Setting</h1>
            <flux:icon.chevron-down class="ms-auto size-4 group-open:rotate-180" />
        </summary>
        @if ($selectedName !== null)
            <form wire:submit="save" class="compact-form border-t border-workspace-line p-4 dark:border-zinc-700">
                <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)]">
                    @foreach ($fields as $field => [$label, $length])
                        <flux:field>
                            <flux:label>{{ $label }}</flux:label>
                            <flux:input wire:model="form.{{ $field }}" :maxlength="$length" />
                            <flux:error name="form.{{ $field }}" />
                        </flux:field>
                    @endforeach
                    <flux:field>
                        <flux:label>Logo Instansi</flux:label>
                        <flux:input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" wire:key="facility-logo-{{ $selectedName }}" />
                        <flux:description>PNG, JPG, atau WebP. Maksimal 2 MB dan 3.000 × 3.000 piksel.</flux:description>
                        <flux:error name="logo" />
                    </flux:field>
                    @if ($preview !== null)
                        <img src="{{ $preview }}" alt="Logo instansi saat ini" class="h-16 w-24 self-center object-contain">
                    @endif
                    <flux:field>
                        <flux:label>Wallpaper Menu Home</flux:label>
                        <flux:input type="file" wire:model="wallpaper" accept="image/png,image/jpeg,image/webp" wire:key="facility-wallpaper-{{ $selectedName }}" />
                        <flux:description>PNG, JPG, atau WebP. Maksimal 4 MB dan 4.096 × 4.096 piksel.</flux:description>
                        <flux:error name="wallpaper" />
                    </flux:field>
                </div>
                <div class="mt-3 flex justify-end">
                    <flux:button type="submit" size="xs" variant="primary" icon="check" class="cursor-pointer" wire:loading.attr="disabled" wire:target="logo,wallpaper,save">Simpan</flux:button>
                </div>
            </form>
        @else
            <p class="border-t border-workspace-line px-4 py-3 text-xs text-workspace-secondary">Pilih instansi dari daftar untuk mengubah pengaturan.</p>
        @endif
    </details>

    <div class="overflow-x-auto rounded-[10px] border border-workspace-line bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <table class="w-full text-left text-compact-table text-workspace-text dark:text-zinc-200">
            <caption class="px-4 py-3 text-left text-section-title font-semibold text-workspace-heading dark:text-zinc-100">Data Setting</caption>
            <thead class="bg-workspace-stripe text-workspace-heading dark:bg-zinc-800 dark:text-zinc-100">
                <tr>
                    @foreach (['Nama Instansi', 'Kabupaten/Kota', 'Provinsi', 'Kontak', 'Email', 'Logo', 'Wallpaper'] as $heading)
                        <th scope="col" class="whitespace-nowrap px-4 py-2">{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($settings as $setting)
                    <tr wire:key="facility-setting-{{ $setting->nama_instansi }}" class="border-t border-workspace-line hover:bg-workspace-stripe dark:border-zinc-700 dark:hover:bg-zinc-800" wire:click="selectSetting(@js($setting->nama_instansi))">
                        <td class="px-4 py-2">
                            <button type="button" wire:click.stop="selectSetting(@js($setting->nama_instansi))" class="cursor-pointer rounded font-semibold text-teal-800 hover:underline focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-teal-300">{{ $setting->nama_instansi }}</button>
                        </td>
                        <td class="px-4 py-2">{{ $setting->kabupaten }}</td>
                        <td class="px-4 py-2">{{ $setting->propinsi }}</td>
                        <td class="px-4 py-2">{{ $setting->kontak }}</td>
                        <td class="px-4 py-2">{{ $setting->email }}</td>
                        <td class="px-4 py-2">{{ $setting->has_logo ? 'Tersedia' : '—' }}</td>
                        <td class="px-4 py-2">{{ $setting->has_wallpaper ? 'Tersedia' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-3">Belum ada data setting di Khanza.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
