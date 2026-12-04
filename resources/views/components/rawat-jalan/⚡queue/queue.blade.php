<section aria-labelledby="outpatient-list-title" class="visit-list-panel">
    <div class="visit-list-toolbar">
        <h2 id="outpatient-list-title" class="sr-only">Daftar Pasien Rawat Jalan</h2>
        @can('view-khanza-cppt')
            <div class="flex flex-wrap items-center gap-2">
                <flux:button type="button" size="xs" icon="speaker-wave" variant="primary" wire:click="prepareCall('direct')" class="enabled:cursor-pointer">Panggil</flux:button>
                <flux:button type="button" size="xs" icon="forward" wire:click="prepareCall('next')" class="enabled:cursor-pointer">Panggil Next</flux:button>
                <flux:button type="button" size="xs" icon="arrow-uturn-left" wire:click="prepareCall('skipped')" class="enabled:cursor-pointer">Panggil Skip</flux:button>
            </div>
        @endcan

        <x-visit-filters :options="$this->visitFilterOptions" label="Filter antrean rawat jalan" />
    </div>
    <flux:error name="queueCall" class="px-3 pb-2" />

    @php($visits = $this->visits)
    @if ($visits === null)
        <flux:text role="status" class="px-[15px] pb-2.5">Daftar rawat jalan Khanza sementara tidak dapat dimuat.</flux:text>
    @else
        <flux:table aria-labelledby="outpatient-list-title" class="compact-table striped-table table-auto! [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5" container:class="visit-table-container">
            <flux:table.columns sticky>
                @can('view-khanza-cppt')
                    <flux:table.column><span class="sr-only">Pilih pasien</span></flux:table.column>
                @endcan
                <flux:table.column>Kode Dokter</flux:table.column>
                <flux:table.column>Nama Dokter</flux:table.column>
                <flux:table.column>No. RM</flux:table.column>
                <flux:table.column>Nama Pasien</flux:table.column>
                <flux:table.column>No. Rawat</flux:table.column>
                <flux:table.column>Poliklinik</flux:table.column>
                <flux:table.column>Jenis Bayar</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column>Status Bayar</flux:table.column>
                <flux:table.column>Peserta Prolanis</flux:table.column>
                <flux:table.column>Peserta PRB</flux:table.column>
                <flux:table.column align="end" sticky>Aksi</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @php($canViewBilling = auth()->user()->can('view-khanza-outpatient-billing'))
                @forelse ($visits as $visit)
                    <flux:table.row wire:key="outpatient-{{ $visit->no_rawat }}">
                        @can('view-khanza-cppt')
                            <flux:table.cell>
                                <input type="radio" name="outpatient-call-visit" wire:model="selectedVisit" value="{{ $visit->no_rawat }}"
                                    aria-label="Pilih {{ $visit->nm_pasien }}" @disabled($visit->tgl_registrasi !== now('Asia/Jakarta')->toDateString() || $visit->stts === 'Batal')
                                    class="size-4 accent-teal-700 enabled:cursor-pointer" />
                            </flux:table.cell>
                        @endcan
                        <flux:table.cell>
                            @if ($visit->kd_dokter && auth()->user()->can('view-khanza-cppt') && preg_match('/\A[0-9]{4}\/[0-9]{2}\/[0-9]{2}\/[0-9]{6}\z/', $visit->no_rawat))
                                <a href="{{ route('rawat-jalan.cppt', ['section' => 'pemeriksaan', 'visit' => $visit->no_rawat]) }}"
                                    aria-label="Buka CPPT untuk kode dokter {{ $visit->kd_dokter }}"
                                    class="inline-flex min-h-6 min-w-10 cursor-pointer items-center justify-center rounded-md border border-blue-100 bg-blue-50 px-2 text-compact-table font-semibold tabular-nums text-blue-800 hover:border-blue-200 hover:bg-blue-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-500 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200 dark:hover:bg-blue-900">
                                    {{ $visit->kd_dokter }}
                                </a>
                            @elseif ($visit->kd_dokter)
                                <span class="inline-flex min-h-6 min-w-10 items-center justify-center rounded-md bg-slate-100 px-2 text-compact-table font-[550] tabular-nums text-slate-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $visit->kd_dokter }}</span>
                            @else
                                —
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $visit->nm_dokter ?? '—' }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($canViewBilling && $visit->no_rkm_medis && preg_match('/\A[0-9]{4}\/[0-9]{2}\/[0-9]{2}\/[0-9]{6}\z/', $visit->no_rawat))
                                <a href="{{ route('rawat-jalan.billing', ['tab' => 'tagihan', 'visit' => $visit->no_rawat]) }}"
                                    aria-label="Buka billing untuk No. RM {{ $visit->no_rkm_medis }}"
                                    class="inline-flex min-h-6 cursor-pointer items-center justify-center rounded-md border border-teal-100 bg-teal-50 px-2 text-compact-table font-semibold tabular-nums text-teal-800 hover:border-teal-200 hover:bg-teal-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200 dark:hover:bg-teal-900">
                                    {{ $visit->no_rkm_medis }}
                                </a>
                            @else
                                {{ $visit->no_rkm_medis ?? '—' }}
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <span @class([
                                'font-[550]',
                                'text-red-700 dark:text-red-300' => filled($visit->peserta_prolanis) && filled($visit->peserta_prb),
                                'text-green-700 dark:text-green-300' => filled($visit->peserta_prolanis) && blank($visit->peserta_prb),
                                'text-workspace-heading dark:text-slate-200' => blank($visit->peserta_prolanis),
                            ])>{{ $visit->nm_pasien ?? '—' }}</span>
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ $visit->no_rawat }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->nm_poli ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->png_jawab ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->stts ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->status_bayar ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ filled($visit->peserta_prolanis) ? $visit->peserta_prolanis : '—' }}</flux:table.cell>
                        <flux:table.cell>{{ filled($visit->peserta_prb) ? $visit->peserta_prb : '—' }}</flux:table.cell>
                        <flux:table.cell align="end" sticky class="bg-white dark:bg-zinc-900">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button type="button" size="xs" variant="ghost" icon="ellipsis-horizontal" aria-label="Aksi kunjungan {{ $visit->no_rawat }}" class="size-6! enabled:cursor-pointer" />
                                <flux:menu>
                                    <flux:menu.item icon="x-circle" variant="danger" disabled>Batalkan antrean BPJS</flux:menu.item>
                                    <flux:menu.item icon="building-office-2" disabled>Kamar Inap</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell :colspan="auth()->user()->can('view-khanza-cppt') ? 13 : 12" class="py-5">Tidak ada kunjungan rawat jalan yang sesuai dengan filter.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @endif
    <flux:modal name="outpatient-queue-call" wire:close="cancelCall" class="w-full max-w-sm">
        @if ($callSelection !== null)
            <div class="space-y-3">
                <flux:heading>Panggilan antrean</flux:heading>
                <p class="text-compact-table"><strong>{{ $callSelection['number'] }}</strong> · {{ $callSelection['patient'] }} · {{ $callSelection['clinicName'] }}</p>
                <flux:error name="queueCall" />
                <div class="flex flex-wrap gap-2">
                    <flux:button type="button" size="xs" variant="primary" wire:click="confirmCall('hadir')" wire:loading.attr="disabled" class="enabled:cursor-pointer">Hadir</flux:button>
                    <flux:button type="button" size="xs" wire:click="confirmCall('tidak_hadir')" wire:loading.attr="disabled" class="enabled:cursor-pointer">Tidak Hadir</flux:button>
                    @if ($callSelection['mode'] === 'skipped')
                        <flux:modal.close><flux:button type="button" size="xs" class="enabled:cursor-pointer">Batal</flux:button></flux:modal.close>
                    @else
                        <flux:button type="button" size="xs" wire:click="confirmCall('skip')" wire:loading.attr="disabled" class="enabled:cursor-pointer">Skip</flux:button>
                    @endif
                </div>
            </div>
        @endif
    </flux:modal>
</section>
