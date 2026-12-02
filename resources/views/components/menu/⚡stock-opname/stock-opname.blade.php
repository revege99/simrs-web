
<div class="flex min-h-0 flex-1 flex-col gap-2"
    x-data="{
        items: [], counts: Object.create(null), query: '', loading: false, failed: false, request: null,
        location: '', formatter: new Intl.NumberFormat('id-ID', { maximumFractionDigits: 6 }),
        init() { this.load(this.$wire.location); },
        destroy() { this.request?.abort(); },
        get visibleItems() {
            const term = this.query.trim().toLocaleLowerCase('id-ID');
            return term === '' ? this.items : this.items.filter(item => item.searchText.includes(term));
        },
        async load(location, preserve = false) {
            if (!preserve || location !== this.location) this.counts = Object.create(null);
            this.location = location;
            this.request?.abort();
            const request = new AbortController();
            this.request = request;
            this.loading = true;
            this.failed = false;
            try {
                const url = new URL(@js(route('stock-opname.inventory')), window.location.origin);
                if (location) url.searchParams.set('location', location);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
                if (!response.ok) throw new Error('Inventory unavailable');
                const { items } = await response.json();
                if (this.request !== request) return;
                this.items = items.map(item => ({
                    ...item,
                    searchText: (item.code + ' ' + (item.name ?? '')).toLocaleLowerCase('id-ID'),
                }));
            } catch (error) {
                if (this.request === request && error.name !== 'AbortError') this.failed = true;
            } finally {
                if (this.request === request) this.loading = false;
            }
        },
        setCount(item, value) {
            const qty = value.trim();
            if (qty === '') {
                delete this.counts[item.code];
                return;
            }
            const previous = this.counts[item.code];
            this.counts[item.code] = { code: item.code, qty, stock: previous?.stock ?? item.stock, price: previous?.price ?? item.price };
        },
        quantity(item) {
            const value = this.counts[item.code]?.qty ?? '';
            return /^[0-9]+(?:[.,][0-9]+)?$/.test(value) ? Number(value.replace(',', '.')) : null;
        },
        difference(item, direction) {
            const qty = this.quantity(item);
            return qty === null || item.stock === null ? null : Math.max(0, direction * (qty - item.stock));
        },
        display(value) { return value === null ? '—' : this.formatter.format(value); },
        submitCounts() {
            if (this.loading || this.failed || !this.location) return;
            this.$wire.confirmSave(Object.values(this.counts).map(item => ({
                ...item,
                qty: /^[0-9]+(?:[.,][0-9]+)?$/.test(item.qty) ? item.qty.replace(',', '.') : null,
            })));
        }
    }"
    x-on:stock-opname-refresh.window="load(location, true)"
    x-on:stock-opname-saved.window="load(location)">
    <section aria-labelledby="stock-opname-title" class="visit-list-panel">
        <div class="visit-list-toolbar">
            <h1 id="stock-opname-title" class="text-section-title font-semibold text-workspace-heading dark:text-zinc-100">Stok Opname</h1>
        </div>
        <div class="compact-form flex shrink-0 flex-wrap items-start gap-3 border-b border-workspace-line p-3 text-compact-table dark:border-zinc-700">
            <div>
                <div class="flex items-center gap-2">
                    <label for="opname-date" class="font-medium">Tanggal Opname</label>
                    <flux:input id="opname-date" type="date" wire:model="date" class="w-36!" />
                </div>

            </div>
            <div>
                <div class="flex items-center gap-2">
                    <label for="opname-location" class="font-medium">Lokasi</label>
                    <flux:select id="opname-location" wire:model="location" x-on:change="load($event.target.value)" class="w-44!">
                        <flux:select.option value="">Pilih lokasi</flux:select.option>
                        @foreach ($this->locations as $code => $name)
                            <flux:select.option :value="(string) $code">{{ $name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

            </div>
            <div class="min-w-56 flex-1">
                <div class="flex items-center gap-2">
                    <label for="opname-note" class="font-medium">Keterangan</label>
                    <flux:input id="opname-note" wire:model="note" maxlength="60" />
                </div>

            </div>
        </div>
        <p x-show="failed" style="display: none" role="alert" class="shrink-0 px-3 py-2 text-xs text-rose-700 dark:text-rose-300">Daftar obat gagal dimuat.</p>
        <div wire:ignore class="flex min-h-0 flex-1 flex-col">
            <flux:table class="compact-table striped-table table-auto! [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5 [&_[data-flux-column]]:py-1"
                aria-label="Daftar barang stok opname" container:class="visit-table-container">
                <flux:table.columns sticky>
                    @foreach (['Qty Real', 'Kode Barang', 'Nama Barang', 'Jenis', 'Satuan', 'Harga', 'Stok', 'Selisih', 'Lebih', 'Nominal Hilang', 'Nominal Lebih'] as $label)
                        <flux:table.column>{{ $label }}</flux:table.column>
                    @endforeach
                </flux:table.columns>
                <flux:table.rows>
                    <template x-for="item in visibleItems" x-bind:key="item.code">
                        <flux:table.row>
                            <flux:table.cell class="relative w-24 min-w-20 border-x p-0!">
                                <input type="text" inputmode="decimal" autocomplete="off" x-bind:aria-label="'Qty real ' + item.name"
                                    x-bind:value="counts[item.code]?.qty ?? ''" x-bind:disabled="!location || loading || failed"
                                    x-bind:aria-invalid="Boolean(counts[item.code]) && quantity(item) === null"
                                    x-on:input="setCount(item, $event.target.value)"
                                    x-on:keydown.enter.prevent="const next = $el.closest('tr').nextElementSibling; next?.querySelector('input:not(:disabled)')?.focus()"
                                    class="absolute inset-0 block h-full w-full rounded-none border-0 bg-blue-50 px-2 text-end text-compact-table tabular-nums focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-teal-600 aria-invalid:ring-1 aria-invalid:ring-rose-500 aria-invalid:ring-inset disabled:opacity-50 dark:bg-zinc-800" />
                            </flux:table.cell>
                            <flux:table.cell><span x-text="item.code"></span></flux:table.cell>
                            <flux:table.cell><span x-text="item.name ?? '—'"></span></flux:table.cell>
                            <flux:table.cell><span x-text="item.type ?? '—'"></span></flux:table.cell>
                            <flux:table.cell><span x-text="item.unit ?? '—'"></span></flux:table.cell>
                            <flux:table.cell align="end"><span x-text="display(item.price)"></span></flux:table.cell>
                            <flux:table.cell align="end"><span x-text="display(item.stock)"></span></flux:table.cell>
                            <flux:table.cell align="end"><span x-text="display(difference(item, -1))"></span></flux:table.cell>
                            <flux:table.cell align="end"><span x-text="display(difference(item, 1))"></span></flux:table.cell>
                            <flux:table.cell align="end"><span x-text="display(difference(item, -1) === null ? null : difference(item, -1) * item.price)"></span></flux:table.cell>
                            <flux:table.cell align="end"><span x-text="display(difference(item, 1) === null ? null : difference(item, 1) * item.price)"></span></flux:table.cell>
                        </flux:table.row>
                    </template>
                    <flux:table.row x-show="!loading && !failed && visibleItems.length === 0" style="display: none">
                        <flux:table.cell colspan="11">Barang tidak ditemukan.</flux:table.cell>
                    </flux:table.row>
                </flux:table.rows>
            </flux:table>
        </div>
    </section>
    <x-medicine-footer label="Tindakan Stok Opname" refresh-action="refreshCatalog" class="-mx-[13px] sm:-mx-[21px]">
        <x-slot:search>
            <flux:input type="search" aria-label="Cari barang" placeholder="Cari kode atau nama barang" x-model="query" maxlength="100"
                class="w-48 min-w-0 max-w-full sm:w-72 [&_input]:h-6!" />
        </x-slot:search>
        <x-slot:actions>
            <flux:button type="button" size="xs" variant="primary" x-on:click="submitCounts()"
                x-bind:disabled="!location || loading || failed || Object.keys(counts).length === 0"
                class="text-compact-table! enabled:cursor-pointer">Simpan</flux:button>
            <flux:button type="button" size="xs" icon="clock" class="text-compact-table!" disabled>Riwayat</flux:button>
        </x-slot:actions>
    </x-medicine-footer>
    <flux:modal name="confirm-stock-opname" wire:close="cancelSave" aria-labelledby="stock-opname-confirmation" class="w-full max-w-md!">
        @if ($pending !== null)
            <x-action-confirmation heading-id="stock-opname-confirmation" heading="Simpan stok opname"
                confirm-label="Ya, simpan" confirm-action="saveOpname">
                Simpan hasil hitung {{ count($pending['counts']) }} barang dan perbarui stok lokasi {{ $this->locations[$pending['location']] ?? $pending['location'] }}?
            </x-action-confirmation>
        @endif
    </flux:modal>
</div>
