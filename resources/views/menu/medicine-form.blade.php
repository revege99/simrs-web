<details class="shrink-0 overflow-hidden rounded-[10px] border border-workspace-line bg-white dark:border-zinc-700 dark:bg-zinc-900"
    wire:ignore.self x-data x-on:medicine-picked.window="$el.open = true">
    <summary class="group flex min-h-11 cursor-pointer list-none items-center gap-2 px-4 py-2.5 text-workspace-heading hover:bg-workspace-stripe focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-zinc-100 dark:hover:bg-zinc-800 [&::-webkit-details-marker]:hidden">
        <flux:icon.cube class="size-4 text-teal-700 dark:text-teal-300" />
        <h1 id="additional-menu-title" class="text-section-title font-semibold">Form Obat, Alkes, dan BHP</h1>
        <flux:icon.chevron-down class="ms-auto size-4 group-open:rotate-180" />
    </summary>

    <form id="medicine-master-form" wire:ignore novalidate
        x-on:submit.prevent="
            $el.closest('details').open = true;
            if ($el.reportValidity()) {
                $wire.submitMedicine(Object.fromEntries(new FormData($el)), $event.submitter?.value === 'replace');
            }
        "
        x-on:medicine-picked.window="
            $el.reset();
            for (const [name, value] of Object.entries($event.detail.fields)) {
                const field = $el.elements.namedItem(name);
                if (field) field.value = value ?? '';
            }
            $el.scrollTop = 0;
        "
        class="compact-form max-h-[48dvh] space-y-3 overflow-auto border-t border-workspace-line px-3 py-2 dark:border-zinc-700">
        @php($options = $this->medicineOptions)
        @php($labelClass = 'text-compact-table font-[550] text-workspace-secondary dark:text-zinc-200')
        @php($fieldClass = 'grid grid-cols-[6rem_minmax(0,1fr)] items-center gap-2')

        <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,1.65fr)_minmax(0,1fr)_minmax(0,1fr)]">
            <fieldset aria-label="Data barang" class="min-w-0 space-y-2">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <div class="{{ $fieldClass }} shrink-0">
                        <label for="medicine-kode_brng" class="{{ $labelClass }}">Kode Barang</label>
                        <flux:input id="medicine-kode_brng" name="kode_brng" maxlength="15" required class="w-24!" />
                    </div>
                    <div class="grid min-w-36 flex-1 grid-cols-[2rem_minmax(0,1fr)] items-center gap-2">
                        <label for="medicine-kode_industri" title="Industri Farmasi" class="{{ $labelClass }}">I.F.</label>
                        <flux:select id="medicine-kode_industri" name="kode_industri" aria-label="Industri Farmasi">
                            <flux:select.option value="">Pilih industri</flux:select.option>
                            @foreach ($options['industry'] as $code => $name)
                                <flux:select.option :value="(string) $code">{{ $name ?: $code }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                </div>

                @foreach (['nama_brng' => ['Nama Barang', 80], 'letak_barang' => ['Kandungan', 100]] as $field => [$label, $maxlength])
                    <div class="{{ $fieldClass }}">
                        <label for="medicine-{{ $field }}" class="{{ $labelClass }}">{{ $label }}</label>
                        <flux:input id="medicine-{{ $field }}" :name="$field" :maxlength="$maxlength" :required="$field === 'nama_brng'" />
                    </div>
                @endforeach

                @foreach (['kode_satbesar' => ['Satuan Besar', 'isi', 'Isi'], 'kode_sat' => ['Satuan Kecil', 'kapasitas', 'Kapasitas']] as $field => [$label, $quantityField, $quantityLabel])
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <div class="{{ $fieldClass }}">
                            <label for="medicine-{{ $field }}" class="{{ $labelClass }}">{{ $label }}</label>
                            <flux:select id="medicine-{{ $field }}" :name="$field" :required="$field === 'kode_satbesar'" class="w-28!">
                                <flux:select.option value="">Pilih satuan</flux:select.option>
                                @foreach ($options['unit'] as $code => $name)
                                    <flux:select.option :value="(string) $code">{{ $name ?: $code }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <div class="flex items-center gap-2">
                            <label for="medicine-{{ $quantityField }}" class="{{ $labelClass }}">{{ $quantityLabel }}</label>
                            <flux:input id="medicine-{{ $quantityField }}" :name="$quantityField" type="number" step="any" min="0" required class="w-20!" />
                        </div>
                    </div>
                @endforeach

                @foreach ([
                    ['kdjns' => ['Jenis', 'type'], 'kode_kategori' => ['Kategori', 'category']],
                    ['kode_golongan' => ['Golongan', 'group']],
                ] as $fields)
                    <div class="flex flex-wrap gap-x-3 gap-y-2">
                        @foreach ($fields as $field => [$label, $lookup])
                            <div @class([
                                $fieldClass.' grow' => $field === 'kode_golongan',
                                $fieldClass => $field === 'kdjns',
                                'flex items-center gap-2' => $field === 'kode_kategori',
                            ])>
                                <label for="medicine-{{ $field }}" class="{{ $labelClass }}">{{ $label }}</label>
                                <flux:select id="medicine-{{ $field }}" :name="$field" :class="$field === 'kode_golongan' ? null : 'w-28!'">
                                    <flux:select.option value="">Pilih {{ strtolower($label) }}</flux:select.option>
                                    @foreach ($options[$lookup] as $code => $name)
                                        <flux:select.option :value="(string) $code">{{ $name ?: $code }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            </div>
                        @endforeach
                    </div>
                @endforeach

            </fieldset>

            @foreach ([
                'Harga Umum (Rp)' => ['dasar' => 'Harga Dasar', 'h_beli' => 'Harga Beli', 'ralan' => 'Rawat Jalan', 'beliluar' => 'Beli Luar', 'jualbebas' => 'Jual Bebas', 'karyawan' => 'Karyawan'],
                'Harga Rawat Inap (Rp)' => ['kelas1' => 'Kelas 1', 'kelas2' => 'Kelas 2', 'kelas3' => 'Kelas 3', 'utama' => 'Utama', 'vip' => 'VIP', 'vvip' => 'VVIP'],
            ] as $heading => $prices)
                <fieldset aria-label="{{ $heading }}" class="min-w-0 space-y-2">
                    @foreach ($prices as $field => $label)
                        <div class="{{ $fieldClass }}">
                            <label for="medicine-{{ $field }}" class="{{ $labelClass }}">{{ $label }}</label>
                            <flux:input id="medicine-{{ $field }}" :name="$field" type="number" step="any" min="0" :required="$field === 'dasar'" class:input="text-end" />
                        </div>
                    @endforeach
                    @if ($loop->first)
                        <div class="{{ $fieldClass }}">
                            <label for="medicine-stokminimal" class="{{ $labelClass }}">Stok Minimal</label>
                            <flux:input id="medicine-stokminimal" name="stokminimal" type="number" step="any" min="0" class="w-20!" />
                        </div>
                    @else
                        <div class="{{ $fieldClass }}">
                            <label for="medicine-expire" class="{{ $labelClass }}">Kedaluwarsa</label>
                            <flux:input id="medicine-expire" name="expire" type="date" class="w-[8.25rem]!" />
                        </div>
                    @endif
                </fieldset>
            @endforeach
        </div>

    </form>
</details>
