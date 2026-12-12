
<section aria-labelledby="sent-pcare-queue-heading" class="visit-list-panel">
    <header class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-workspace-line bg-white px-4 py-2.5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex items-center gap-2.5">
            <span class="grid size-8 place-items-center rounded-lg bg-teal-50 text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                <flux:icon.paper-airplane class="size-4" aria-hidden="true" />
            </span>
            <h1 id="sent-pcare-queue-heading" class="text-sm font-semibold text-workspace-heading dark:text-zinc-100">Antrean Terkirim PCare</h1>
        </div>
    </header>
    <div class="visit-list-toolbar">
        <form wire:submit="applyDates" aria-label="Filter antrean terkirim PCare" class="compact-form flex flex-wrap items-center gap-2" novalidate>
            <div class="w-44 max-w-full">
                <flux:input type="search" aria-label="Pencarian" placeholder="Nama pasien atau nomor" wire:model.live.debounce.300ms="search"
                    x-on:keydown.enter="if (! $event.isComposing) $event.preventDefault()" maxlength="75" />
            </div>
            <div role="group" aria-labelledby="sent-pcare-queue-period" class="flex max-w-full items-center gap-1.5">
                <span id="sent-pcare-queue-period" class="shrink-0 text-compact-table font-[550]">Tgl.</span>
                <flux:input type="date" aria-label="Tanggal kirim awal" wire:model="startDate" class="w-[8.25rem]! min-w-0" required />
                <span aria-hidden="true">-</span>
                <flux:input type="date" aria-label="Tanggal kirim akhir" wire:model="endDate" class="w-[8.25rem]! min-w-0" required />
            </div>
            <flux:button type="submit" size="xs" icon="check" aria-label="Cari" title="Cari" class="size-[30px]! enabled:cursor-pointer" />
            <flux:error name="startDate" class="text-compact-table!" />
            <flux:error name="endDate" class="text-compact-table!" />
        </form>
    </div>

    @php($rows = $this->rows)
    @if ($rows === null)
        <flux:text role="status" class="p-4">Daftar antrean sementara tidak dapat dimuat.</flux:text>
    @else
        <flux:table aria-label="Daftar antrean terkirim PCare"
            class="compact-table striped-table table-auto! whitespace-nowrap [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5"
            container:class="visit-table-container">
            <flux:table.columns sticky>
                <flux:table.column>Nama Pasien</flux:table.column>
                <flux:table.column>No. RM</flux:table.column>
                <flux:table.column>No. Rawat</flux:table.column>
                <flux:table.column>Waktu Kirim</flux:table.column>
                <flux:table.column>Kode Respons</flux:table.column>
                <flux:table.column>Message</flux:table.column>
                <flux:table.column align="end">Aksi</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($rows as $row)
                    <flux:table.row wire:key="sent-pcare-queue-{{ $row->id }}">
                        <flux:table.cell><span class="font-[550] text-workspace-heading dark:text-slate-200">{{ $row->nm_pasien ?? '—' }}</span></flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $row->no_rkm_medis ?? '—' }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $row->no_rawat }}</flux:table.cell>
                        <flux:table.cell class="tabular-nums">{{ $row->tgl_kirim }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($row->worker_state === 'sending')
                                <flux:badge size="sm" color="amber">Sedang dikirim</flux:badge>
                            @elseif ($row->status_code !== null)
                                <flux:badge size="sm" :color="in_array((int) $row->status_code, [200, 201], true) ? 'emerald' : 'zinc'">
                                    {{ $row->status_code }}
                                </flux:badge>
                            @else
                                —
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <span class="block w-80 max-w-[65vw] truncate">
                                {{ filled($row->message) ? mb_substr($row->message, 0, 120).(mb_strlen($row->message) > 120 ? '…' : '') : '—' }}
                            </span>
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:button type="button" size="xs" variant="ghost" icon="trash"
                                wire:click="confirmDeletion({{ $row->id }})" :disabled="$row->worker_state === 'sending'"
                                aria-label="Hapus catatan antrean {{ $row->no_rawat }}, {{ $row->tgl_kirim }}"
                                title="Hapus" class="size-6! text-rose-700! enabled:cursor-pointer dark:text-rose-300!" />
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="7" class="py-8 text-center">Tidak ada catatan antrean yang ditemukan.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        @if ($rows->hasPages())
            <flux:pagination :paginator="$rows" class="border-t border-workspace-line px-4 py-2 dark:border-zinc-700" />
        @endif
    @endif

    <flux:modal name="sent-pcare-queue-delete" wire:close="cancelDeletion"
        aria-labelledby="sent-pcare-queue-delete-heading" class="w-full max-w-md!">
        @if ($pendingDeletion !== null)
            <x-action-confirmation heading-id="sent-pcare-queue-delete-heading" heading="Hapus catatan antrean?"
                confirm-label="Ya, hapus" confirm-action="deleteQueue" :danger="true"
                note="Catatan di Khanza akan dihapus. Antrean di BPJS tetap tercatat dan worker bisa mencoba mengirimnya kembali.">
                {{ $pendingDeletion['nm_pasien'] ?? 'Pasien' }} · {{ $pendingDeletion['no_rawat'] }} · {{ $pendingDeletion['tgl_kirim'] }}
            </x-action-confirmation>
        @endif
    </flux:modal>
</section>
