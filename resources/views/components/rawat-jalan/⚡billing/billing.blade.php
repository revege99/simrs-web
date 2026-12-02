<div class="flex h-[calc(100dvh-4rem)] min-w-0 flex-col gap-2 overflow-hidden px-[13px] pt-2 sm:px-[21px]">
    @php($visit = $this->visit)
    @php($details = $this->details)
    @php($receipt = $this->receipt)

    <section class="visit-list-panel" aria-labelledby="outpatient-billing-title">
        <header class="flex shrink-0 items-center gap-4 overflow-x-auto whitespace-nowrap border-b border-workspace-line bg-workspace-stripe/60 px-3 py-2 dark:border-zinc-800 dark:bg-zinc-900">
            <h1 id="outpatient-billing-title" class="shrink-0 text-section-title font-semibold text-workspace-heading dark:text-zinc-100">Billing Rawat Jalan</h1>
            <dl class="flex shrink-0 items-center gap-4 border-s border-workspace-line ps-4 text-compact-table dark:border-zinc-700">
                <div class="flex gap-1.5"><dt>No. Rawat</dt><dd class="font-semibold tabular-nums">{{ $visit->no_rawat }}</dd></div>
                <div class="flex gap-1.5"><dt>No. RM</dt><dd class="font-semibold">{{ $visit->no_rkm_medis }}</dd></div>
                <div><dt class="sr-only">Pasien</dt><dd class="font-semibold">{{ $visit->nm_pasien ?? '—' }}</dd></div>
                <div><dt class="sr-only">Poliklinik</dt><dd>{{ $visit->nm_poli ?? '—' }}</dd></div>
                <div><dt class="sr-only">Dokter</dt><dd>{{ $visit->nm_dokter ?? '—' }}</dd></div>
                <div><dt class="sr-only">Penjamin</dt><dd>{{ $visit->png_jawab ?? '—' }}</dd></div>
                <div><dt class="sr-only">Waktu Registrasi</dt><dd class="tabular-nums">{{ $visit->tgl_registrasi }} {{ $visit->jam_reg }}</dd></div>
            </dl>
        </header>
        <div class="visit-list-toolbar !gap-x-2 !gap-y-0 !p-0">
            <nav aria-label="Tab billing rawat jalan" class="flex flex-wrap items-stretch">
                @foreach ($this->tabs as $key => $label)
                    <a href="{{ route('rawat-jalan.billing', ['tab' => $key, 'visit' => $visitNumber]) }}"
                        @if ($tab === $key) aria-current="page" @endif
                        @class([
                            'cursor-pointer px-3 py-1.5 text-compact-table font-semibold focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-teal-600',
                            'workspace-active' => $tab === $key,
                            'text-workspace-heading hover:bg-workspace-stripe dark:text-zinc-200 dark:hover:bg-zinc-800' => $tab !== $key,
                        ])>{{ $label }}</a>
                @endforeach
            </nav>
            <dl id="nota" class="ms-auto flex flex-wrap items-center justify-end gap-x-3 gap-y-0 whitespace-nowrap px-3 py-1 text-compact-table">
                <div class="flex gap-1.5"><dt class="font-semibold">Status Bayar</dt><dd>{{ $visit->status_bayar }}</dd></div>
                <div class="flex gap-1.5">
                    <dt class="font-semibold">No. Nota</dt>
                    <dd @if ($receipt) title="{{ $receipt->tanggal }} {{ $receipt->jam }}" @endif>{{ $receipt->no_nota ?? '—' }}</dd>
                </div>
            </dl>
        </div>

        <div class="min-h-0 flex-1 overflow-auto overscroll-contain">
            @if ($details === null)
                <p role="alert" class="p-4 text-sm text-rose-700 dark:text-rose-300">Data billing belum dapat dibaca dari Khanza.</p>
            @elseif ($tab === 'tagihan')
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-workspace-line px-3 py-2 text-compact-table">
                    <p class="font-semibold">{{ $details['saved'] ? 'Billing tersimpan di Khanza' : 'Estimasi tagihan sebelum billing disimpan' }}</p>
                    <p class="font-semibold">Total tagihan <span class="ms-1 tabular-nums">{{ $this->rupiah($details['total']) }}</span></p>
                </div>
                <flux:table class="compact-table striped-table [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5" aria-label="Data tagihan">
                    <flux:table.columns>
                        @foreach (['Kategori', 'Rincian', 'Biaya Satuan', 'Jumlah', 'Tambahan', 'Total'] as $label)
                            <flux:table.column>{{ $label }}</flux:table.column>
                        @endforeach
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($details['rows'] as $row)
                            <flux:table.row>
                                <flux:table.cell>{{ $row['category'] }}</flux:table.cell>
                                <flux:table.cell>{{ $row['name'] }}</flux:table.cell>
                                <flux:table.cell align="end">{{ $this->rupiah($row['unit']) }}</flux:table.cell>
                                <flux:table.cell align="end">{{ $row['qty'] }}</flux:table.cell>
                                <flux:table.cell align="end">{{ $row['extra'] != 0 ? $this->rupiah($row['extra']) : '—' }}</flux:table.cell>
                                <flux:table.cell align="end" class="font-semibold">{{ $this->rupiah($row['total']) }}</flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="6">Belum ada rincian tagihan.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            @elseif ($tab === 'pembayaran')
                @include('outpatient-billing-payments', ['payment' => $details])
            @else
                <flux:table class="compact-table striped-table [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5" aria-label="Status permintaan">
                    <flux:table.columns>
                        @foreach (['Layanan', 'No. Permintaan / Resep', 'Tanggal', 'Jam', 'Dokter', 'Status'] as $label)
                            <flux:table.column>{{ $label }}</flux:table.column>
                        @endforeach
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($details as $item)
                            <flux:table.row>
                                <flux:table.cell>{{ $item['type'] }}</flux:table.cell>
                                <flux:table.cell>{{ $item['number'] }}</flux:table.cell>
                                <flux:table.cell>{{ $item['date'] }}</flux:table.cell>
                                <flux:table.cell>{{ $item['time'] === '00:00:00' ? '—' : $item['time'] }}</flux:table.cell>
                                <flux:table.cell>{{ $item['nm_dokter'] ?? '—' }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:badge size="sm" :color="$item['served'] ? 'emerald' : 'amber'">{{ $item['served'] ? 'Sudah Terlayani' : 'Belum Terlayani' }}</flux:badge>
                                </flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="6">Belum ada permintaan layanan untuk kunjungan ini.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            @endif
        </div>
    </section>

    <footer aria-label="Tindakan Billing Rawat Jalan" class="shrink-0 border-t border-workspace-line bg-white px-3 py-2 dark:border-zinc-800 dark:bg-zinc-900 print:hidden [&_button:enabled]:cursor-pointer [&_a]:cursor-pointer">
        <div class="flex flex-wrap items-center gap-2">
            <flux:button type="submit" form="outpatient-payment-form" icon="check" size="xs" variant="primary" class="text-compact-table!"
                :disabled="$tab !== 'pembayaran' || ($details['posted'] ?? true)"
                wire:loading.attr="disabled" wire:target="savePayment">Simpan</flux:button>
            <flux:button :href="route('rawat-jalan.billing', ['tab' => 'pembayaran', 'visit' => $visitNumber]).'#nota'" icon="document-text" size="xs" class="text-compact-table!">Nota</flux:button>
            <flux:button type="button" icon="trash" size="xs" variant="danger" class="text-compact-table!" disabled>Hapus</flux:button>
            <flux:button :href="route('rawat-jalan.index')" icon="arrow-left" size="xs" class="ms-auto text-compact-table!">Keluar</flux:button>
        </div>
    </footer>
</div>