
<section aria-label="Penerimaan Obat, Alkes dan BHP"
    class="flex h-[calc(100dvh-4rem)] flex-col gap-2 overflow-hidden px-3 pt-2 sm:px-5"
    x-data="{
        items: @js($items),
        search: '',
        limit: 80,
        header: { invoice: '', order: '', arrival: @js($today), date: @js($today), due: @js($today), supplier: '', officer: '', location: '', tax: '11', stamp: '0' },
        submitReceipt() {
            const decimal = value => String(value ?? '').trim().replace(',', '.');
            const header = Object.fromEntries(Object.entries(this.header).map(([key, value]) => [key, value.trim()]));
            header.tax = decimal(header.tax);
            header.stamp = decimal(header.stamp);
            const lines = this.items.filter(item => {
                const qty = decimal(item.quantity);
                return qty !== '' && Number(qty) !== 0;
            }).map(item => ({
                code: item.code, unit: item.buyCode, pack: item.pack, quantity: decimal(item.quantity),
                price: decimal(item.price), discount: decimal(item.discount) || '0',
                expiry: item.expiry || null, batch: (item.batch ?? '').trim() || null, updateMaster: !!item.updateMaster,
            }));
            this.$wire.confirmReceipt(header, lines);
        },
        get matches() {
            const terms = this.search.trim().toLowerCase().split(/\s+/);
            return this.items.filter(item => terms.every(term => (item.code + ' ' + item.name).toLowerCase().includes(term)));
        },
        get rows() {
            return this.matches.slice(0, this.limit);
        },
        refreshCatalog(items) {
            const previous = new Map(this.items.map(item => [item.code, item]));
            this.items = items.map(item => {
                const draft = previous.get(item.code);
                if (!draft) return item;
                for (const field of ['quantity', 'discount', 'batch', 'updateMaster', 'editedPrice', 'editedExpiry']) {
                    item[field] = draft[field];
                }
                if (draft.editedPrice) item.price = draft.price;
                if (draft.editedExpiry) item.expiry = draft.expiry;
                return item;
            });
        },
        revealRows(table) {
            if (table.scrollHeight - table.scrollTop - table.clientHeight < 120 && this.limit < this.matches.length) {
                this.limit += 80;
            }
        },
        number(value) {
            return Number(String(value ?? '').replace(',', '.')) || 0;
        },
        subtotal(item) {
            return Math.round(this.number(item.quantity) * this.number(item.price) * 100) / 100;
        },
        discount(item) {
            return Math.round(this.subtotal(item) * Math.min(100, Math.max(0, this.number(item.discount)))) / 100;
        },
        money(value) {
            return value.toLocaleString('id-ID', { maximumFractionDigits: 2 });
        }
    }" x-on:receipt-catalog-refreshed="refreshCatalog($event.detail.items)"
    x-on:medicine-receipt-saved="items = $event.detail.items; header.invoice = ''; header.order = ''; search = ''">
    <div class="compact-form grid max-h-[40dvh] shrink-0 gap-x-6 gap-y-1.5 overflow-y-auto rounded-lg border border-workspace-line bg-white p-3 lg:grid-cols-2 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="grid grid-cols-2 content-start gap-x-3 gap-y-1.5">
            @foreach (['invoice' => ['No. Faktur', 'text'], 'arrival' => ['Tgl. Datang', 'date'], 'date' => ['Tgl. Faktur', 'date'], 'order' => ['SP/Order', 'text'], 'due' => ['Jatuh Tempo', 'date'], 'tax' => ['PPN (%)', 'text'], 'stamp' => ['Meterai (Rp)', 'text']] as $key => [$label, $type])
                <label @class(['flex min-w-0 items-center gap-2 text-compact-table', 'col-span-2' => $loop->first])>
                    <span class="w-[4.75rem] shrink-0">{{ $label }}</span>
                    <flux:input :type="$type" x-model="header.{{ $key }}" :maxlength="$type === 'text' ? 20 : null" class="min-w-0 max-w-56" />
                </label>
            @endforeach
        </div>
        <div class="grid gap-y-1.5">
            @foreach ($lookups as $label => $options)
                @php($key = ['Supplier' => 'supplier', 'Petugas' => 'officer', 'Lokasi' => 'location'][$label])
                <div class="flex items-center gap-2 text-compact-table" x-data="{ options: @js((object) $options->all()) }">
                    <label for="receipt-{{ strtolower($label) }}" class="w-16 shrink-0">{{ $label }}</label>
                    <flux:select id="receipt-{{ strtolower($label) }}" size="sm" class="min-w-0 max-w-28" x-model="header.{{ $key }}">
                        <option value="">Pilih</option>
                        @foreach ($options as $code => $name)
                            <option value="{{ $code }}">{{ $code }} — {{ $name }}</option>
                        @endforeach
                    </flux:select>
                    <flux:input readonly :aria-label="'Nama '.$label" class="min-w-0 flex-1" x-bind:value="options[header.{{ $key }}] ?? ''" />
                </div>
            @endforeach
        </div>
    </div>

    @php($entry = 'absolute inset-0 block h-full w-full rounded-none border-0 bg-blue-50 px-2 text-compact-table tabular-nums focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-teal-600 invalid:ring-1 invalid:ring-rose-500 invalid:ring-inset dark:bg-zinc-800')
    <div x-ref="catalog" x-on:scroll.throttle.150ms="revealRows($el)" class="min-h-0 flex-1 overflow-auto rounded-lg border border-workspace-line bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <flux:table class="compact-table min-w-[82rem] table-auto! [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5 [&_[data-flux-column]]:py-1">
            <flux:table.columns>
                @foreach (['Qty', 'Satuan Beli', 'Kode Barang', 'Nama Barang', 'Satuan', 'G', 'Kedaluwarsa', 'Harga', 'Subtotal', 'Diskon %', 'Diskon (Rp)', 'Total', 'No. Batch', 'Isi'] as $heading)
                    <flux:table.column>{{ $heading }}</flux:table.column>
                @endforeach
            </flux:table.columns>
            <flux:table.rows>
                <template x-for="item in rows" x-bind:key="item.code">
                    <flux:table.row x-bind:class="number(item.quantity) > 0 ? 'bg-blue-50 dark:bg-blue-950' : ''">
                        <flux:table.cell class="relative w-20 border-x p-0!">
                            <input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" class="{{ $entry }} text-end" x-model="item.quantity" x-bind:aria-label="'Qty ' + item.name">
                        </flux:table.cell>
                        <flux:table.cell x-text="item.purchaseUnit || '—'" />
                        <flux:table.cell x-text="item.code" />
                        <flux:table.cell x-text="item.name" />
                        <flux:table.cell x-text="item.unit || '—'" />
                        <flux:table.cell>
                            <input type="checkbox" class="cursor-pointer accent-teal-700" x-model="item.updateMaster" x-bind:aria-label="'Perbarui master ' + item.name" title="Tandai pembaruan master barang">
                        </flux:table.cell>
                        <flux:table.cell class="relative w-36 border-x p-0!">
                            <input type="date" class="{{ $entry }}" x-model="item.expiry" x-on:input="item.editedExpiry = true" x-bind:aria-label="'Kedaluwarsa ' + item.name">
                        </flux:table.cell>
                        <flux:table.cell class="relative w-28 border-x p-0!">
                            <input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" class="{{ $entry }} text-end" x-model="item.price" x-on:input="item.editedPrice = true" x-bind:aria-label="'Harga ' + item.name">
                        </flux:table.cell>
                        <flux:table.cell align="end" x-text="money(subtotal(item))" />
                        <flux:table.cell class="relative w-20 border-x p-0!">
                            <input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" class="{{ $entry }} text-end" x-model="item.discount" x-bind:aria-label="'Diskon persen ' + item.name">
                        </flux:table.cell>
                        <flux:table.cell align="end" x-text="money(discount(item))" />
                        <flux:table.cell align="end" x-text="money(subtotal(item) - discount(item))" />
                        <flux:table.cell class="relative w-28 border-x p-0!">
                            <input type="text" class="{{ $entry }}" x-model="item.batch" x-bind:aria-label="'No. batch ' + item.name">
                        </flux:table.cell>
                        <flux:table.cell align="end" x-text="item.pack ?? '—'" />
                    </flux:table.row>
                </template>
                <tr x-show="rows.length === 0" x-cloak>
                    <td colspan="14" class="px-3 py-3 text-compact-table">Barang tidak ditemukan.</td>
                </tr>
            </flux:table.rows>
        </flux:table>
    </div>

    <x-medicine-footer class="-mx-3 sm:-mx-5">
        <x-slot:search>
            <flux:input type="search" placeholder="Cari kode atau nama barang" aria-label="Cari barang" maxlength="100"
                class="w-48 min-w-0 max-w-full sm:w-72 [&_input]:h-6!" x-model="search" x-effect="search; limit = 80; $refs.catalog.scrollTop = 0" />
        </x-slot:search>
        <x-slot:actions>
            <flux:button type="button" size="xs" variant="primary" x-on:click="submitReceipt()" wire:loading.attr="disabled"
                wire:target="confirmReceipt,saveReceipt" class="text-compact-table! enabled:cursor-pointer">Simpan</flux:button>
            <flux:button type="button" size="xs" class="text-compact-table!" disabled>Ganti</flux:button>
        </x-slot:actions>
    </x-medicine-footer>
    <flux:modal name="confirm-medicine-receipt" wire:close="cancelReceipt" aria-labelledby="receipt-confirm-heading" class="w-full max-w-md!">
        @if ($pending !== null)
            <x-action-confirmation heading-id="receipt-confirm-heading" heading="Konfirmasi penerimaan barang"
                confirm-label="Ya, simpan" confirm-action="saveReceipt" :error="$errors->first('receipt')">
                Simpan faktur <strong>{{ $pending['header']['invoice'] }}</strong> dan tambahkan stok untuk {{ count($pending['items']) }} barang?
            </x-action-confirmation>
        @endif
    </flux:modal>
</section>
