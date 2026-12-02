<section class="visit-list-panel print:overflow-visible" aria-labelledby="pharmacy-title">
    @php($list = $section === 'daftar')
    @php($detail = $list && $tab === 'detail')
    @php($allowed = $this->canViewPrescriptions)
    @php($prescriptions = $allowed ? $this->prescriptions : null)

    <div class="visit-list-toolbar">
        <h2 id="pharmacy-title" class="text-section-title font-semibold text-workspace-heading dark:text-slate-200">
            {{ $list ? 'Daftar Resep Dokter' : 'No. Resep' }}
        </h2>
        @if ($list && $allowed)
            <div class="ms-auto flex gap-1 print:hidden" aria-label="Tampilan resep">
                @foreach (['resep' => 'Resep', 'detail' => 'Detail'] as $key => $label)
                    <button type="button" wire:click="showTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}"
                        @class([
                            'cursor-pointer rounded-md px-3 py-1.5 text-xs font-semibold focus-visible:outline-2 focus-visible:outline-blue-500',
                            'workspace-active' => $tab === $key,
                            'text-slate-600 hover:bg-slate-100 dark:text-zinc-300 dark:hover:bg-zinc-800' => $tab !== $key,
                        ])>{{ $label }}</button>
                @endforeach
            </div>
        @endif
    </div>

    @if ($allowed)
        <div class="compact-form flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-b border-workspace-line px-[15px] py-2.5 dark:border-zinc-800 print:hidden">
            <flux:input type="search"
                :aria-label="$list ? 'Cari resep' : 'Cari No. Resep'"
                :placeholder="$list ? 'No. resep, pasien, atau dokter' : 'Masukkan No. Resep lengkap'"
                :maxlength="$list ? 100 : 14"
                wire:model.live.debounce.300ms="search" class="w-full sm:w-60!" />
            @if ($list)
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-compact-table font-[550] text-workspace-secondary dark:text-zinc-300">
                    <label for="pharmacy-start-date">Tgl. Peresepan</label>
                    <div class="flex items-center gap-1.5">
                        <flux:input id="pharmacy-start-date" type="date" wire:model.live.change="date" class="w-[8.25rem]!" required />
                        <span aria-hidden="true">–</span>
                        <flux:input aria-label="Tanggal akhir peresepan" type="date" wire:model.live.change="endDate" :min="$date" class="w-[8.25rem]!" required />
                    </div>
                </div>
                <div class="flex items-center gap-2 text-compact-table font-[550] text-workspace-secondary dark:text-zinc-300">
                    <label for="pharmacy-service-status">Status</label>
                    <flux:select id="pharmacy-service-status" wire:model.live.change="serviceStatus" class="w-40!">
                        <flux:select.option value="pending">Belum Dilayani</flux:select.option>
                        <flux:select.option value="served">Sudah Terlayani</flux:select.option>
                    </flux:select>
                </div>
                @if ($date !== '' && $endDate !== '' && $endDate < $date)
                    <p role="alert" class="basis-full text-xs text-rose-700 dark:text-rose-300">Tanggal akhir harus sama dengan atau setelah tanggal awal.</p>
                @endif
            @endif
        </div>
    @endif

    @if (! $allowed || $prescriptions === null)
        <p role="status" class="px-[15px] py-4 text-xs text-slate-600 dark:text-zinc-300">
            {{ $allowed ? 'Daftar resep Khanza sementara tidak dapat dimuat.' : 'Akun Anda tidak memiliki hak akses untuk membuka data resep di menu ini.' }}
        </p>
    @else
        <flux:table aria-labelledby="pharmacy-title" :class="'compact-table table-auto! print:whitespace-normal'.($detail ? '' : ' striped-table')"
            container:class="visit-table-container print:[&>ui-table-scroll-area]:overflow-visible">
            <flux:table.columns sticky>
                @if ($list && ! $detail)
                    <flux:table.column class="w-8 print:hidden"><span class="sr-only">Pilih</span></flux:table.column>
                @endif
                @foreach ($detail ? ['No. Resep', 'Tgl. Resep', 'Resep', 'Aturan Pakai', 'Poli', 'Status', 'Pasien', 'Dokter'] : ['No. Resep', 'Tgl. Resep', 'Jam Peresepan', 'No. Rawat', 'No. RM', 'Nama Pasien', 'Dokter', 'Status', 'Poli', 'Jenis Bayar', 'Tgl. Validasi', 'Jam Validasi', 'Tgl. Penyerahan', 'Jam Penyerahan'] as $heading)
                    <flux:table.column>{{ $heading }}</flux:table.column>
                @endforeach
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($prescriptions as $recipe)
                    @php($served = ! in_array($recipe->tgl_perawatan, [null, '0000-00-00'], true))
                    @php($handedOver = ! in_array($recipe->tgl_penyerahan, [null, '0000-00-00'], true))
                    @if ($detail)
                        <flux:table.row wire:key="pharmacy-detail-{{ $recipe->no_resep }}-{{ $recipe->item_type }}-{{ $recipe->group_code }}-{{ $recipe->item_code }}"
                            :class="(int) $recipe->visit_group % 2 === 0 ? 'bg-[#dceafe] dark:bg-[#25364b]' : null">
                            <flux:table.cell>
                                <div>{{ $recipe->no_resep }}</div>
                                <div class="text-zinc-500 dark:text-zinc-400">No. Rawat {{ $recipe->no_rawat }}</div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $recipe->tgl_peresepan }}</flux:table.cell>
                            <flux:table.cell>
                                {{ $recipe->item_name ?? '—' }}
                                @if ($recipe->compound_name && $recipe->item_code !== null)
                                    <div class="text-zinc-500 dark:text-zinc-400">{{ $recipe->compound_name }}</div>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $recipe->aturan_pakai ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $recipe->nm_poli ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $served ? 'Sudah Terlayani' : 'Belum Dilayani' }}</flux:table.cell>
                            <flux:table.cell><span class="font-[550] text-workspace-heading dark:text-slate-200">{{ $recipe->nm_pasien ?? '—' }}</span></flux:table.cell>
                            <flux:table.cell>{{ $recipe->nm_dokter ?? '—' }}</flux:table.cell>
                        </flux:table.row>
                    @else
                        <flux:table.row wire:key="pharmacy-recipe-{{ $recipe->no_resep }}">
                            @if ($list)
                                <flux:table.cell class="print:hidden">
                                    <input type="checkbox" wire:model="selectedRecipes" value="{{ $recipe->no_resep }}"
                                        aria-label="Pilih resep {{ $recipe->no_resep }}" class="size-4 cursor-pointer align-middle accent-slate-800">
                                </flux:table.cell>
                            @endif
                            <flux:table.cell>
                                @if ($this->canOpenValidation && ! $served && ! $handedOver)
                                    <a href="{{ route('farmasi.validasi', ['careType' => $careType, 'recipe' => $recipe->no_resep]) }}"
                                        aria-label="Validasi resep {{ $recipe->no_resep }}"
                                        class="inline-flex cursor-pointer rounded-md bg-blue-50 px-2 py-1 font-semibold text-blue-800 hover:bg-blue-100 focus-visible:outline-2 focus-visible:outline-blue-500 dark:bg-blue-950 dark:text-blue-200">
                                        {{ $recipe->no_resep }}
                                    </a>
                                @else
                                    {{ $recipe->no_resep }}
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>{{ $recipe->tgl_peresepan }}</flux:table.cell>
                            <flux:table.cell>{{ $recipe->jam_peresepan }}</flux:table.cell>
                            <flux:table.cell>{{ $recipe->no_rawat }}</flux:table.cell>
                            <flux:table.cell>{{ $recipe->no_rkm_medis }}</flux:table.cell>
                            <flux:table.cell><span class="font-[550] text-workspace-heading dark:text-slate-200">{{ $recipe->nm_pasien ?? '—' }}</span></flux:table.cell>
                            <flux:table.cell>{{ $recipe->nm_dokter ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $served ? 'Sudah Terlayani' : 'Belum Dilayani' }}</flux:table.cell>
                            <flux:table.cell>{{ $recipe->nm_poli ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $recipe->png_jawab ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $served ? $recipe->tgl_perawatan : '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $served ? ($recipe->jam ?? '—') : '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $handedOver ? $recipe->tgl_penyerahan : '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $handedOver ? ($recipe->jam_penyerahan ?? '—') : '—' }}</flux:table.cell>
                        </flux:table.row>
                    @endif
                @empty
                    <flux:table.row>
                        <flux:table.cell :colspan="$detail ? 8 : ($list ? 15 : 14)">
                            {{ ! $list && trim($search) === '' ? 'Masukkan No. Resep untuk melihat hasil.' : 'Tidak ada resep yang sesuai.' }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
        <flux:pagination :paginator="$prescriptions" class="shrink-0 px-[15px] print:hidden" />
    @endif

    @if ($list)
        <footer aria-label="Tindakan resep" class="mt-auto flex shrink-0 flex-wrap items-center gap-2 border-t border-workspace-line bg-white px-3 py-2.5 dark:border-zinc-800 dark:bg-zinc-900 print:hidden [&_button:enabled]:cursor-pointer">
            <flux:button type="button" size="sm" icon="check-circle" wire:click="openValidation"
                :disabled="! $this->canOpenValidation"
                x-bind:disabled="! @js($this->canOpenValidation) || $wire.selectedRecipes.length !== 1">Validasi</flux:button>
            <flux:button type="button" size="sm" icon="pencil-square" disabled>Ubah</flux:button>
            <flux:button type="button" size="sm" icon="trash" variant="danger" disabled>Hapus</flux:button>
            <flux:button type="button" size="sm" icon="hand-raised" disabled>Penyerahan</flux:button>
            <div class="ms-auto flex flex-wrap gap-2">
                <flux:button type="button" size="sm" icon="printer" x-on:click="window.print()" :disabled="$prescriptions === null || $prescriptions->isEmpty()">Cetak</flux:button>
                <flux:button type="button" size="sm" icon="chart-bar" disabled>Rekap</flux:button>
            </div>
            <flux:error name="selectedRecipes" class="basis-full" />
        </footer>
    @endif
</section>
