<form id="outpatient-payment-form" wire:key="payment-form-{{ $payment['posted'] ? 'posted' : 'draft' }}" class="compact-form space-y-3 p-3 text-compact-table" x-on:submit.prevent="submitPayment()"
    x-data="{
        categories: @js($payment['categoryAmounts']),
        included: @js(array_keys($payment['categoryAmounts'])),
        otherCharges: @js($payment['otherCharges']),
        posted: @js($payment['posted']),
        version: @js($payment['version']),
        accounts: @js($payment['payments']),
        receivables: @js($payment['receivables']),
        formatter: new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
        amount(value) { const amount = Number(value); return Number.isFinite(amount) ? Math.max(0, amount) : 0; },
        get total() { return this.included.reduce((sum, category) => sum + this.categories[category], this.otherCharges); },
        get paid() { return this.accounts.reduce((sum, row) => sum + this.amount(row.amount), 0); },
        get debt() { return this.receivables.reduce((sum, row) => sum + this.amount(row.amount ?? row.balance), 0); },
        get tax() { return this.accounts.reduce((sum, row) => sum + this.taxFor(row), 0); },
        get difference() { return this.paid + this.debt - this.total; },
        taxFor(row) {
            if (this.posted) return row.tax;
            const singlePayment = this.accounts.filter(account => this.amount(account.amount) > 0).length === 1 && this.debt === 0;
            const amount = this.amount(row.amount);
            return Math.round((singlePayment ? Math.min(amount, Math.max(0, this.total)) : amount) * row.rate / 100);
        },
        money(value) { return 'Rp ' + this.formatter.format(value); },
        submitPayment() {
            if (this.posted) return;
            const entered = rows => rows.filter(row => row.amount !== null && row.amount !== '' && Number(row.amount) !== 0);
            this.$wire.savePayment({
                version: this.version,
                categories: [...this.included],
                payments: entered(this.accounts).map(({ name, amount }) => ({ name, amount })),
                receivables: entered(this.receivables).map(({ name, amount, due }) => ({ name, amount, due })),
            });
        }
    }">
    <fieldset class="flex flex-wrap gap-x-2 gap-y-0.5" aria-label="Komponen tagihan" @disabled($payment['posted'])>
        @foreach ($payment['categoryAmounts'] as $label => $amount)
            <label class="inline-flex items-center gap-1">
                <input type="checkbox" class="size-3 accent-teal-700 enabled:cursor-pointer" value="{{ $label }}" x-model="included" checked>
                <span>{{ $label }}</span>
            </label>
        @endforeach
    </fieldset>
    <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,3fr)_minmax(14rem,1fr)]">
        <dl class="grid min-w-0 gap-2 lg:col-start-2 lg:row-start-1">
            <div class="flex items-center justify-between gap-3 rounded-md border border-workspace-line px-3 py-2">
                <dt>Total Tagihan</dt><dd class="font-semibold tabular-nums" x-text="money(total)">{{ $this->rupiah($payment['total']) }}</dd>
            </div>
            <div class="flex items-center justify-between gap-3 rounded-md border border-workspace-line px-3 py-2">
                <dt>Tagihan + PPN</dt><dd class="font-semibold tabular-nums" x-text="money(total + tax)"></dd>
            </div>
            <div class="flex items-center justify-between gap-3 rounded-md border border-workspace-line px-3 py-2">
                <dt x-text="difference < 0 ? 'Kekurangan' : (debt > 0 ? 'Kelebihan' : 'Kembali')">Kekurangan</dt>
                <dd class="font-semibold tabular-nums" :class="difference < 0 && 'text-rose-700 dark:text-rose-300'" x-text="money(difference)"></dd>
            </div>
        </dl>

        <div class="min-w-0 space-y-3 lg:col-start-1 lg:row-start-1">
            <section class="overflow-hidden rounded-md border border-workspace-line" aria-labelledby="billing-pay-account">
                <div class="flex justify-between gap-3 border-b border-workspace-line bg-workspace-stripe/60 px-3 py-2 dark:bg-zinc-800">
                    <h2 id="billing-pay-account" class="font-semibold" x-text="debt > 0 ? 'Uang Muka' : 'Bayar'">Bayar</h2>
                    <output class="font-semibold tabular-nums" x-text="money(paid)"></output>
                </div>
                <div class="max-h-48 overflow-auto">
                    <flux:table class="compact-table striped-table [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5" aria-label="Akun pembayaran">
                        <flux:table.columns sticky>
                            @foreach (['Nama Akun', 'Bayar', 'PPN (%)', 'PPN (Rp)'] as $label)
                                <flux:table.column>{{ $label }}</flux:table.column>
                            @endforeach
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($payment['payments'] as $index => $row)
                                <flux:table.row>
                                    <flux:table.cell>{{ $row['name'] }}</flux:table.cell>
                                    <flux:table.cell align="end" :class="$payment['posted'] ? '' : 'relative w-28 border-x p-0!'">
                                        @if ($payment['posted'])
                                            {{ $row['amount'] === null ? '—' : $this->rupiah($row['amount']) }}
                                        @else
                                            <input type="number" min="0" step="0.01" inputmode="decimal" aria-label="Bayar {{ $row['name'] }}"
                                                class="absolute inset-0 block h-full w-full rounded-none border-0 bg-blue-50 px-2 text-end tabular-nums [appearance:textfield] focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-teal-600 dark:bg-zinc-800 [&::-webkit-inner-spin-button]:m-0 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:m-0 [&::-webkit-outer-spin-button]:appearance-none"
                                                x-model.number="accounts[{{ $index }}].amount">
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell align="end">{{ $row['rate'] }}</flux:table.cell>
                                    <flux:table.cell align="end"><span x-text="money(taxFor(accounts[{{ $index }}]))">{{ $this->rupiah($row['tax']) }}</span></flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row><flux:table.cell colspan="4">Belum ada akun bayar.</flux:table.cell></flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </div>
            </section>
            <section class="overflow-hidden rounded-md border border-workspace-line" aria-labelledby="billing-receivable">
                <div class="flex justify-between gap-3 border-b border-workspace-line bg-workspace-stripe/60 px-3 py-2 dark:bg-zinc-800">
                    <h2 id="billing-receivable" class="font-semibold">Piutang</h2>
                    <output class="font-semibold tabular-nums" x-text="money(debt)"></output>
                </div>
                <div class="max-h-48 overflow-auto">
                    <flux:table class="compact-table striped-table [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5" aria-label="Akun piutang">
                        <flux:table.columns sticky>
                            <flux:table.column>Nama Akun</flux:table.column>
                            <flux:table.column>Piutang</flux:table.column>
                            @if ($payment['posted'])
                                <flux:table.column>Sisa Piutang</flux:table.column>
                            @endif
                            <flux:table.column>Jatuh Tempo</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($payment['receivables'] as $index => $row)
                                <flux:table.row>
                                    <flux:table.cell>{{ $row['name'] }}</flux:table.cell>
                                    @if ($payment['posted'])
                                        <flux:table.cell align="end">{{ $row['amount'] === null ? '—' : $this->rupiah($row['amount']) }}</flux:table.cell>
                                        <flux:table.cell align="end">{{ $row['balance'] === null ? '—' : $this->rupiah($row['balance']) }}</flux:table.cell>
                                        <flux:table.cell>{{ $row['amount'] === null && $row['balance'] === null ? '—' : ($row['due'] ?: '—') }}</flux:table.cell>
                                    @else
                                        <flux:table.cell align="end" class="relative w-28 border-x p-0!">
                                            <input type="number" min="0" step="0.01" inputmode="decimal" aria-label="Piutang {{ $row['name'] }}"
                                                class="absolute inset-0 block h-full w-full rounded-none border-0 bg-blue-50 px-2 text-end tabular-nums [appearance:textfield] focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-teal-600 dark:bg-zinc-800 [&::-webkit-inner-spin-button]:m-0 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:m-0 [&::-webkit-outer-spin-button]:appearance-none"
                                                x-model.number="receivables[{{ $index }}].amount">
                                        </flux:table.cell>
                                        <flux:table.cell>
                                            <input type="date" aria-label="Jatuh tempo {{ $row['name'] }}"
                                                class="h-6 rounded-md border border-workspace-line px-2 dark:bg-zinc-800"
                                                x-model="receivables[{{ $index }}].due">
                                        </flux:table.cell>
                                    @endif
                                </flux:table.row>
                            @empty
                                <flux:table.row><flux:table.cell :colspan="$payment['posted'] ? 4 : 3">Belum ada akun piutang.</flux:table.cell></flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </div>
            </section>

        </div>
    </div>
</form>