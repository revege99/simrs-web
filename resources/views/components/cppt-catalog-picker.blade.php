@props(['type', 'stock' => ['depot' => null, 'items' => []]])

<form
    id="cppt-catalog-form"
    wire:ignore
    x-data="{
        endpoint: @js(route('rawat-jalan.cppt.catalog', ['type' => $type])),
        @if ($type === 'medicines')
        directionsEndpoint: @js(route('rawat-jalan.cppt.catalog', ['type' => 'directions'])),
        directionChoices: null,
        directionSearch: '',
        directionTarget: null,
        directionsLoading: false,
        directionsFailed: false,
        get filteredDirections() {
            const search = this.directionSearch.trim().toLocaleLowerCase('id-ID');
            return (this.directionChoices ?? []).filter(choice => choice.toLocaleLowerCase('id-ID').includes(search));
        },
        async loadDirections() {
            if (this.directionsLoading || this.directionChoices !== null) return;
            this.directionsLoading = true;
            this.directionsFailed = false;
            try {
                const response = await fetch(this.directionsEndpoint, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Directions unavailable');
                const catalogue = await response.json();
                this.directionChoices = catalogue.items.map(item => item.name);
            } catch {
                this.directionsFailed = true;
            } finally {
                this.directionsLoading = false;
            }
        },
        openDirections(item) {
            this.directionTarget = item.code;
            this.directionSearch = '';
            this.$flux.modal('cppt-directions').show();
            this.loadDirections();
        },
        chooseDirection(choice) {
            if (choice === undefined) return;
            const item = this.selected.find(item => item.code === this.directionTarget);
            if (item) item.directions = choice;
            this.$flux.modal('cppt-directions').close();
        },
        focusDirections(item, event) {
            if (event.shiftKey || event.isComposing || !this.setQuantity(item, event.target)) return;
            event.preventDefault();
            const row = event.target.closest('tr');
            this.$nextTick(() => row?.querySelector('[data-prescription-directions]')?.focus());
        },
        @endif
        stock: @js($stock),
        items: [],
        selected: [],
        @if ($type === 'medicines')
        promoted: [],
        @else
        get promoted() {
            return this.selected;
        },
        @endif
        @if ($type === 'diagnoses')
        isSelected(code) {
            return this.selected.some(item => item.code === code);
        },
        @endif
        search: '',
        limit: 40,
        loading: {{ $type === 'medicines' ? 'true' : 'false' }},
        failed: false,
        @if ($type === 'diagnoses')
        searchTimer: null,
        searchRequest: 0,
        @endif
        searchCatalog(value) {
            this.search = value;
            this.limit = 40;
            @if ($type === 'diagnoses')
            clearTimeout(this.searchTimer);
            this.searchRequest++;
            this.items = [];
            this.failed = false;
            this.loading = this.search.trim() !== '';
            if (this.loading) this.searchTimer = setTimeout(() => this.load(), 1500);
            @endif
        },
        async load() {
            const url = new URL(this.endpoint);
            @if ($type === 'diagnoses')
            const query = this.search.trim();
            if (!query) return;
            const request = ++this.searchRequest;
            url.searchParams.set('q', query);
            @endif
            this.loading = true;
            this.failed = false;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error('Catalogue unavailable');
                const catalogue = await response.json();
                @if ($type === 'diagnoses')
                if (request !== this.searchRequest) return;
                this.items = Object.freeze([...new Map(catalogue.items.map(item => [item.code, item])).values()]);
                @else
                this.items = Object.freeze(catalogue.items.map(item => ({
                    ...item,
                    searchText: (item.code + ' ' + item.name).toLocaleLowerCase('id-ID'),
                })));
                @endif
            } catch {
                this.failed = {{ $type === 'diagnoses' ? 'request === this.searchRequest || this.failed' : 'true' }};
            } finally {
                @if ($type === 'diagnoses')
                if (request === this.searchRequest) this.loading = false;
                @else
                this.loading = false;
                @endif
            }
        },
        get matches() {
            @if ($type === 'medicines')
            const words = this.search.trim().toLocaleLowerCase('id-ID').split(/\s+/).filter(Boolean);
            @endif
            const pinnedCodes = new Set(this.promoted.map(item => item.code));
            const matches = [];
            for (const item of this.items) {
                if (pinnedCodes.has(item.code)@if ($type === 'medicines') || !words.every(word => item.searchText.includes(word))@endif) continue;
                matches.push(item);
                if (matches.length > this.limit) break;
            }
            return matches;
        },
        get rows() {
            const rows = [...this.promoted, ...this.matches.slice(0, this.limit)];
            @if ($type === 'medicines')
            const selectedByCode = new Map(this.selected.map(item => [item.code, item]));
            return rows.map(item => selectedByCode.get(item.code) ?? item);
            @else
            return rows;
            @endif
        },
        resetPicker() {
            this.selected = [];
            @if ($type === 'medicines')
            this.promoted = [];
            @endif
            this.searchCatalog('');
        },
        select(item, quantity) {
            const index = this.selected.findIndex(selected => selected.code === item.code);
            if (!Number.isFinite(quantity) || quantity <= 0) {
                if (index >= 0) this.selected.splice(index, 1);
                return;
            }
            if (index < 0) {
                this.selected.push({ ...item, quantity });
            } else {
                this.selected[index].quantity = quantity;
            }
        },
        setQuantity(item, input) {
            const value = input.value.trim();
            const quantity = Number(value.replace(',', '.'));
            if (value !== '' && (!/^[0-9]+(?:[.,][0-9]+)?$/.test(value) || !Number.isFinite(quantity))) {
                input.setCustomValidity('Qty harus berupa angka, misalnya 2 atau 2,5.');
                input.setAttribute('aria-invalid', 'true');
                input.reportValidity();
                return false;
            }
            input.value = value;
            this.select(item, quantity);
            return quantity > 0;
        },
        available(code) {
            if (!this.stock.depot) return '—';
            return Object.hasOwn(this.stock.items, code) ? this.stock.items[code] : 0;
        }
    }"
    @if ($type === 'medicines') x-init="load()" @endif
    x-on:submit.prevent="$wire.saveCatalog(selected.map(item => ({
        code: item.code,
        @if ($type === 'diagnoses')
        nonSpesialis: item.nonSpesialis ?? null
        @else
        quantity: item.quantity, directions: item.directions ?? ''
        @endif
    })))"
    x-on:cppt-catalog-saved.window="resetPicker()"
    x-on:cppt-catalog-reset.window="resetPicker()"
    @if ($type === 'medicines') x-on:cppt-promote-catalog.window="promoted = selected.map(({ quantity, directions, ...item }) => item)" @endif
    x-on:cppt-search-catalog.window="searchCatalog($event.detail)"
    class="space-y-3"
>
    <p x-show="loading" role="status" class="text-xs text-slate-600 dark:text-zinc-300">{{ $type === 'diagnoses' ? 'Mencari diagnosa di PCare…' : 'Memuat katalog…' }}</p>
    <div x-show="failed" class="flex items-center gap-2">
        <p role="alert" class="text-xs text-rose-700 dark:text-rose-300">{{ $type === 'diagnoses' ? 'Referensi diagnosa PCare sementara tidak tersedia.' : 'Katalog sementara tidak dapat dimuat.' }}</p>
        <flux:button type="button" size="xs" x-on:click="load()">Muat ulang</flux:button>
    </div>

    <div x-show="{{ $type === 'diagnoses' ? 'selected.length > 0 || (!loading && !failed)' : '!loading && !failed' }}" class="space-y-2">
        <flux:table class="compact-table table-auto! [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
            <flux:table.columns>
                <flux:table.column>{{ $type === 'diagnoses' ? 'Pilih' : 'Qty' }}</flux:table.column>
                @if ($type === 'medicines')
                    <flux:table.column>Aturan Pakai</flux:table.column>
                @endif
                <flux:table.column>Kode</flux:table.column>
                <flux:table.column>{{ $type === 'diagnoses' ? 'Diagnosa' : 'Obat' }}</flux:table.column>
                @if ($type === 'medicines')
                    <flux:table.column>Satuan</flux:table.column>
                    <flux:table.column>Stok</flux:table.column>
                @else
                    <flux:table.column class="w-28">Nonspesialis</flux:table.column>
                @endif
            </flux:table.columns>
            <flux:table.rows>
                <template x-for="item in rows" x-bind:key="item.code">
                    <flux:table.row x-bind:class="{{ $type === 'diagnoses' ? 'isSelected(item.code)' : 'item.quantity > 0' }} ? 'bg-blue-50 dark:bg-blue-950' : ''">
                        @if ($type === 'medicines')
                            <flux:table.cell align="end" class="relative w-24 border-x p-0!">
                                <input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" autocomplete="off"
                                    x-bind:aria-label="'Qty ' + item.name"
                                    x-bind:value="item.quantity ?? ''"
                                    x-on:input="$event.target.setCustomValidity(''); $event.target.removeAttribute('aria-invalid')"
                                    x-on:change="setQuantity(item, $event.target)"
                                    x-on:keydown.enter.prevent="focusDirections(item, $event)"
                                    x-on:keydown.tab="focusDirections(item, $event)"
                                    class="absolute inset-0 block h-full w-full rounded-none border-0 bg-blue-50 px-2 text-end text-compact-table tabular-nums focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-teal-600 aria-invalid:ring-1 aria-invalid:ring-rose-500 aria-invalid:ring-inset dark:bg-zinc-800"
                                />
                            </flux:table.cell>
                            <flux:table.cell class="w-64">
                                <template x-if="item.quantity > 0">
                                    <div class="flex items-center gap-1.5" x-id="['cppt-directions-input']">
                                        <input type="text" data-prescription-directions maxlength="150" x-bind:id="$id('cppt-directions-input')" x-bind:aria-label="'Aturan pakai ' + item.name"
                                            placeholder="Ketik atau tekan F4" x-model="item.directions"
                                            aria-keyshortcuts="F4 Alt+ArrowRight"
                                            x-on:keydown.f4.prevent="openDirections(item)"
                                            x-on:keydown.alt.arrow-right.prevent="openDirections(item)"
                                            class="h-6 w-44 rounded-[5px] border border-[#dfe6f0] px-2 text-compact-table dark:border-zinc-700 dark:bg-zinc-900"
                                        />
                                        <x-cppt-dictation-button :field="null" label="Aturan Pakai" kind="replace-text"
                                            x-bind:data-dictation-field="$id('cppt-directions-input')" />
                                        <flux:button type="button" size="xs" icon="list-bullet" class="h-6! cursor-pointer"
                                            aria-label="Pilih aturan pakai dari master" title="Pilih aturan pakai (F4)"
                                            x-on:click="openDirections(item)" />
                                    </div>
                                </template>
                            </flux:table.cell>
                        @else
                            <flux:table.cell class="w-14">
                                <input type="checkbox" x-bind:aria-label="'Pilih ' + item.name"
                                    x-bind:checked="isSelected(item.code)"
                                    x-on:change="select(item, $event.target.checked ? 1 : 0)"
                                    class="size-4 cursor-pointer accent-blue-600"
                                />
                            </flux:table.cell>
                        @endif
                        <flux:table.cell><span x-text="item.code"></span></flux:table.cell>
                        <flux:table.cell><span x-text="item.name"></span></flux:table.cell>
                        @if ($type === 'medicines')
                            <flux:table.cell><span x-text="item.unit"></span></flux:table.cell>
                            <flux:table.cell><span x-text="available(item.code)"></span></flux:table.cell>
                        @else
                            <flux:table.cell><span x-text="item.nonSpesialis == null ? '—' : String(item.nonSpesialis)"></span></flux:table.cell>
                        @endif
                    </flux:table.row>
                </template>
            </flux:table.rows>
        </flux:table>

        <p x-show="rows.length === 0" role="status" class="text-xs text-slate-600 dark:text-zinc-300"
            @if ($type === 'diagnoses') x-text="search.trim() ? 'Tidak ada hasil yang cocok.' : 'Ketik kode atau nama diagnosa untuk mencari di PCare.'" @endif> {{ $type === 'medicines' ? 'Tidak ada hasil yang cocok.' : '' }}</p>
        <flux:button type="button" size="xs" x-show="matches.length > limit" x-on:click="limit += 40">Tampilkan lebih banyak</flux:button>
    </div>
    @if ($type === 'medicines')
        <flux:modal name="cppt-directions" aria-labelledby="cppt-directions-title" class="w-full max-w-sm!">
            <div class="space-y-3">
                <flux:heading id="cppt-directions-title">Pilih Aturan Pakai</flux:heading>
                <div class="compact-form">
                    <flux:input type="search" aria-label="Cari aturan pakai" placeholder="Cari aturan pakai"
                        x-model="directionSearch" x-on:keydown.enter.prevent
                        x-on:keydown.arrow-down.prevent="$refs.directionOptions.querySelector('button')?.focus()" autofocus />
                </div>
                <p x-show="directionsLoading" role="status" class="text-xs">Memuat aturan pakai…</p>
                <div x-show="directionsFailed" class="flex items-center gap-2 text-xs">
                    <p role="alert">Master aturan pakai sementara tidak tersedia.</p>
                    <flux:button type="button" size="xs" x-on:click="loadDirections()">Muat ulang</flux:button>
                </div>
                <p x-show="directionChoices !== null && filteredDirections.length === 0" role="status" class="text-xs">Tidak ada aturan pakai yang cocok.</p>
                <ul x-ref="directionOptions" class="max-h-56 space-y-1 overflow-auto">
                    <template x-for="choice in filteredDirections" x-bind:key="choice">
                        <li>
                            <button type="button" x-text="choice" x-on:click="chooseDirection(choice)"
                                class="w-full cursor-pointer rounded-md px-2.5 py-2 text-start text-xs hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-blue-500 dark:hover:bg-zinc-800"></button>
                        </li>
                    </template>
                </ul>
            </div>
        </flux:modal>
    @endif
</form>
