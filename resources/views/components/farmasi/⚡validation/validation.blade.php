<section aria-labelledby="pharmacy-validation-title" class="visit-list-panel"
    x-data="{
        original: @js($medicines),
        stock: @js($stock),
        drafts: [],
        catalog: null,
        showCatalog: false,
        loading: false,
        failed: false,
        search: '',
        limit: 40,
        init() {
            this.drafts = this.original.map(item => ({ ...item, draft: true }));
        },
        get searchWords() {
            return this.search.trim().toLocaleLowerCase('id-ID').split(/\s+/).filter(Boolean);
        },
        get catalogMatches() {
            if (!this.showCatalog || this.catalog === null) return [];
            const words = this.searchWords;
            const draftCodes = new Set(this.drafts.map(item => item.code));
            const matches = [];
            for (const item of this.catalog) {
                if (draftCodes.has(item.code) || !words.every(word => item.searchText.includes(word))) continue;
                matches.push(item);
                if (matches.length > this.limit) break;
            }
            return matches;
        },
        get rows() {
            if (this.showCatalog) return [...this.drafts, ...this.catalogMatches.slice(0, this.limit)];
            const words = this.searchWords;
            return this.drafts.filter(item => words.every(word => (item.code + ' ' + (item.name ?? '')).toLocaleLowerCase('id-ID').includes(word)));
        },
        get changes() {
            return this.drafts.flatMap((item, index) => {
                const previous = this.original[index];
                const name = item.name ?? item.code;
                const quantity = String(item.quantity ?? '').trim();
                if (quantity === '') return previous ? ['Dihapus: ' + name] : [];
                if (!previous) return ['Ditambahkan: ' + name + ' · Qty ' + quantity + ' · ' + (item.directions || 'Aturan pakai belum diisi')];

                const changes = [];
                if (quantity !== String(previous.quantity)) changes.push('Qty ' + name + ': ' + previous.quantity + ' → ' + quantity);
                if (item.directions !== previous.directions) changes.push('Aturan pakai ' + name + ': ' + (item.directions || 'belum diisi'));
                return changes;
            });
        },
        async loadCatalog() {
            if (this.catalog !== null || this.loading) return;
            this.loading = true;
            this.failed = false;
            try {
                const response = await fetch(@js(route('farmasi.katalog-obat')), { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Catalog unavailable');
                const { items } = await response.json();
                this.catalog = items.map(item => ({
                    ...item,
                    searchText: (item.code + ' ' + item.name).toLocaleLowerCase('id-ID'),
                }));
            } catch {
                this.failed = true;
            } finally {
                this.loading = false;
            }
        },
        updateQuantity(item, input) {
            const value = input.value.trim();
            const valid = value === '' || (/^[0-9]+(?:[.,][0-9]+)?$/.test(value) && Number.isFinite(Number(value.replace(',', '.'))) && Number(value.replace(',', '.')) > 0);
            input.setCustomValidity(valid ? '' : 'Qty harus berupa angka lebih dari nol.');
            if (!valid) {
                input.reportValidity();
                return;
            }

            if (item.draft) {
                item.quantity = value;
            } else if (value !== '') {
                this.drafts.push({ ...item, quantity: value, directions: '', draft: true });
            }
        },
        available(code) {
            if (!this.stock.depot) return '—';
            return Object.hasOwn(this.stock.items, code) ? this.stock.items[code] : 0;
        }
    }">
    <header aria-label="Identitas dan waktu validasi" class="compact-form shrink-0 border-b border-workspace-line bg-white px-3 py-2 dark:border-zinc-800 dark:bg-zinc-900">
        <h2 id="pharmacy-validation-title" class="sr-only">Validasi Resep</h2>
        <x-jakarta-clock time="validationTime" running="clockRunning"
            class="flex flex-wrap items-center gap-x-3 gap-y-2 text-compact-table font-[550] text-workspace-secondary dark:text-zinc-300">
            @foreach ([
                'number' => ['No. Resep', $prescription['no_resep'], 'w-32!'],
                'visit' => ['No. Rawat', $prescription['no_rawat'], 'w-36!'],
                'medical-record' => ['No. RM', $prescription['no_rkm_medis'], 'w-24!'],
                'patient' => ['Nama Pasien', $prescription['nm_pasien'], 'w-44!'],
                'doctor' => ['Dokter', $prescription['nm_dokter'], 'w-44!'],
            ] as $key => [$label, $value, $width])
                <div class="flex items-center gap-2">
                    <label for="pharmacy-validation-{{ $key }}" class="whitespace-nowrap">{{ $label }}</label>
                    <flux:input id="pharmacy-validation-{{ $key }}" :value="$value ?? ''" :class="$width" readonly />
                </div>
            @endforeach
            <div class="flex flex-wrap items-center gap-2">
                <label for="pharmacy-validation-date" class="whitespace-nowrap">Tgl. Validasi</label>
                <flux:input id="pharmacy-validation-date" type="date" wire:model="validationDate" class="w-[8.25rem]!" />
                <flux:input aria-label="Jam validasi" type="time" step="1" wire:model="validationTime"
                    x-bind:readonly="$wire.clockRunning" :readonly="$clockRunning" class="w-28!" />
                <flux:checkbox aria-label="Jalankan jam validasi otomatis" title="Jalankan jam validasi otomatis"
                    wire:model="clockRunning" class="mt-0!" />
            </div>
        </x-jakarta-clock>
    </header>

    <div class="min-h-0 flex-1 space-y-4 overflow-auto overscroll-contain p-3 sm:p-4">
        <div class="compact-form flex flex-wrap items-center gap-3">
            <flux:input type="search" aria-label="Cari obat" placeholder="Cari kode atau nama obat"
                x-model="search" x-on:input="limit = 40" class="w-full sm:w-64!" />
            <flux:button type="button" size="sm" icon="list-bullet"
                aria-label="Tampilkan katalog obat" title="Tampilkan katalog obat"
                x-bind:aria-pressed="showCatalog ? 'true' : 'false'"
                x-on:click="showCatalog = !showCatalog; if (showCatalog) loadCatalog()"
                class="h-[30px]! cursor-pointer aria-pressed:bg-blue-100! aria-pressed:text-blue-800! dark:aria-pressed:bg-blue-900! dark:aria-pressed:text-blue-100!" />
        </div>
        <p x-show="showCatalog && loading" style="display: none" role="status" class="text-xs">Memuat katalog obat…</p>
        <div x-show="showCatalog && failed" style="display: none" class="flex items-center gap-2 text-xs">
            <p role="alert">Katalog obat sementara tidak tersedia.</p>
            <flux:button type="button" size="xs" x-on:click="loadCatalog()">Muat ulang</flux:button>
        </div>
        <flux:table aria-label="Obat validasi resep" class="compact-table table-auto!">
            <flux:table.columns>
                @foreach (['Qty', 'Aturan Pakai', 'Kode', 'Obat', 'Satuan', 'Stok'] as $label)
                    <flux:table.column>{{ $label }}</flux:table.column>
                @endforeach
            </flux:table.columns>
            <flux:table.rows>
                <template x-for="item in rows" x-bind:key="item.code">
                    <flux:table.row x-bind:class="item.draft && item.quantity !== '' ? 'bg-blue-50 dark:bg-blue-950/40' : ''">
                        <flux:table.cell class="w-24">
                            <input type="text" inputmode="decimal" autocomplete="off" x-bind:value="item.quantity ?? ''"
                                x-bind:aria-label="'Qty ' + (item.name ?? item.code)"
                                x-on:input="$el.setCustomValidity('')" x-on:change="updateQuantity(item, $el)"
                                x-on:keydown.enter.prevent="$el.blur()"
                                class="h-[30px] w-16 rounded-[5px] border border-workspace-line px-2 text-end text-xs invalid:border-rose-500 dark:border-zinc-700">
                        </flux:table.cell>
                        <flux:table.cell class="w-56">
                            <template x-if="item.draft && item.quantity !== ''">
                                <input type="text" maxlength="150" x-model="item.directions"
                                    x-bind:aria-label="'Aturan pakai ' + (item.name ?? item.code)"
                                    class="h-[30px] w-44 rounded-[5px] border border-workspace-line px-2 text-xs dark:border-zinc-700">
                            </template>
                        </flux:table.cell>
                        <flux:table.cell><span x-text="item.code"></span></flux:table.cell>
                        <flux:table.cell><span x-text="item.name ?? item.code"></span></flux:table.cell>
                        <flux:table.cell><span x-text="item.unit ?? '—'"></span></flux:table.cell>
                        <flux:table.cell><span x-text="available(item.code)"></span></flux:table.cell>
                    </flux:table.row>
                </template>
            </flux:table.rows>
        </flux:table>
        <p x-show="rows.length === 0 && !loading" style="display: none" role="status" class="text-xs">Tidak ada obat yang cocok.</p>
        <flux:button type="button" size="xs" x-show="catalogMatches.length > limit"
            style="display: none" x-on:click="limit += 40">Tampilkan lebih banyak</flux:button>

        @if ($compounds !== [])
            <section class="space-y-2 rounded-lg border border-workspace-line p-3 text-xs dark:border-zinc-800">
                <h3 class="font-semibold">Racikan dari resep dokter</h3>
                @foreach ($compounds as $compound)
                    <div class="border-t border-workspace-line pt-2 dark:border-zinc-800">
                        <p><strong>{{ $compound['name'] }}</strong> · Qty {{ $compound['quantity'] }} · {{ $compound['directions'] }}</p>
                        <ul class="ms-5 list-disc">
                            @foreach ($compound['ingredients'] as $ingredient)
                                <li>{{ $ingredient['name'] }} · Qty {{ $ingredient['quantity'] }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </section>
        @endif

        <section x-show="changes.length > 0" style="display: none" class="space-y-1 rounded-lg border border-workspace-line p-3 text-xs dark:border-zinc-800">
            <h3 class="font-semibold">Ringkasan perubahan</h3>
            <ul class="ms-5 list-disc">
                <template x-for="(change, index) in changes" x-bind:key="index"><li x-text="change"></li></template>
            </ul>
        </section>
    </div>
    <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-workspace-line p-3 dark:border-zinc-800">
        <flux:button :href="route($prescription['status'] === 'ranap' ? 'farmasi.rawat-inap' : 'farmasi.index')" size="sm" icon="arrow-left">Kembali</flux:button>
        @if (! $this->canPost)
            <p class="text-xs text-slate-600 dark:text-zinc-300">Penyimpanan web tersedia bagi petugas dengan izin pemberian obat untuk resep Rawat Jalan tanpa batch atau racikan.</p>
        @endif
        <flux:button type="button" variant="primary" size="sm" :disabled="! $this->canPost"
            class="enabled:cursor-pointer" wire:loading.attr="disabled" wire:target="saveValidation"
            x-on:click="
                const invalid = $root.querySelector('input:invalid');
                if (invalid) invalid.reportValidity();
                else $wire.saveValidation(drafts.filter(item => String(item.quantity ?? '').trim() !== '').map(item => ({
                    code: item.code, quantity: Number(String(item.quantity).replace(',', '.')), directions: (item.directions ?? '').trim()
                })));
            ">Simpan Validasi</flux:button>
        <flux:error name="submission" class="basis-full" />
    </footer>
</section>
