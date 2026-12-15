<section @if ($callVisit === null) aria-labelledby="outpatient-list-title" class="visit-list-panel" @endif>
    @php($canCallQueue = ! $online && auth()->user()->can('view-khanza-cppt'))
    @if ($callVisit !== null)
        <flux:button type="button" size="xs" icon="speaker-wave" variant="primary" wire:click="prepareCall('direct')"
            wire:loading.attr="disabled" wire:target="prepareCall" class="enabled:cursor-pointer">Panggil</flux:button>
    @else
    <div class="visit-list-toolbar">
        <h2 id="outpatient-list-title" class="sr-only">{{ $online ? 'Daftar Pasien Kunjungan Online' : 'Daftar Pasien Rawat Jalan' }}</h2>
        @if ($canCallQueue)
            <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                <flux:button type="button" size="xs" icon="speaker-wave" variant="primary" wire:click="prepareCall('direct')" class="enabled:cursor-pointer">Panggil</flux:button>
                <flux:button type="button" size="xs" icon="forward" wire:click="prepareCall('next')" class="enabled:cursor-pointer">Panggil Next</flux:button>
                <flux:button type="button" size="xs" icon="arrow-uturn-left" wire:click="prepareCall('skipped')" class="enabled:cursor-pointer">Panggil Skip</flux:button>
            </div>
        @endif

        <x-visit-filters :options="$this->visitFilterOptions" :label="$online ? 'Filter kunjungan online' : 'Filter antrean rawat jalan'" :mobile-layout="true" />
    </div>
    @if ($canCallQueue)
        <flux:error name="queueCall" class="px-3 pb-2" />
    @endif

    @php($visits = $this->visits)
    @if ($visits === null)
        <flux:text role="status" class="px-[15px] pb-2.5">{{ $online ? 'Daftar kunjungan online' : 'Daftar rawat jalan' }} Khanza sementara tidak dapat dimuat.</flux:text>
    @else
        <flux:table aria-labelledby="outpatient-list-title" class="compact-table striped-table table-auto! [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5" container:class="visit-table-container">
            <flux:table.columns sticky>
                @if ($canCallQueue)
                    <flux:table.column><span class="sr-only">Pilih pasien</span></flux:table.column>
                @endif
                <flux:table.column>Kode Dokter</flux:table.column>
                <flux:table.column>Nama Dokter</flux:table.column>
                <flux:table.column>No. RM</flux:table.column>
                <flux:table.column>Nama Pasien</flux:table.column>
                <flux:table.column>No. Rawat</flux:table.column>
                <flux:table.column>Sumber</flux:table.column>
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
                    @php($cancelled = $visit->stts === 'Batal')
                    @php($paid = ! $cancelled && $visit->status_bayar === 'Sudah Bayar')
                    @php($bpjs = strtoupper(trim((string) $visit->kd_pj)) === 'BPJ' || strtoupper(trim((string) $visit->png_jawab)) === 'BPJS')
                    @php($hasProlanis = filled($visit->peserta_prolanis))
                    @php($hasPrb = filled($visit->peserta_prb))
                    @php($rowText = match (true) {
                            $hasProlanis && $hasPrb => $paid ? 'text-red-300' : ($bpjs || $cancelled ? 'text-red-700' : 'text-red-700 dark:text-red-300'),
                            $hasProlanis => $paid ? 'text-green-300' : ($bpjs || $cancelled ? 'text-green-700' : 'text-green-700 dark:text-green-300'),
                            $paid => 'text-white',
                            $bpjs || $cancelled => 'text-black',
                            default => 'text-black dark:text-white',
                    })
                    @php($rowBackground = match (true) {
                            $cancelled => 'bg-amber-300!',
                            $paid => 'bg-black!',
                            $bpjs => 'bg-[#E0F5E9]!',
                            default => '',
                    })
                    <flux:table.row wire:key="outpatient-{{ $visit->no_rawat }}" class="{{ $rowBackground }} {{ $rowText }} [&>[data-flux-cell]]:text-inherit!">
                        @if ($canCallQueue)
                            <flux:table.cell>
                                <input type="radio" name="outpatient-call-visit" wire:model="selectedVisit" value="{{ $visit->no_rawat }}"
                                    aria-label="Pilih {{ $visit->nm_pasien }}" @disabled($visit->tgl_registrasi !== now('Asia/Jakarta')->toDateString() || $visit->stts === 'Batal')
                                    class="size-4 accent-teal-700 enabled:cursor-pointer" />
                            </flux:table.cell>
                        @endif
                        <flux:table.cell>
                            @if ($visit->kd_dokter && auth()->user()->can('view-khanza-cppt') && preg_match('/\A[0-9]{4}\/[0-9]{2}\/[0-9]{2}\/[0-9]{6}\z/', $visit->no_rawat))
                                <a href="{{ route('rawat-jalan.cppt', ['section' => 'pemeriksaan', 'visit' => $visit->no_rawat, 'check_queue_call' => 1]) }}"
                                    aria-label="Buka CPPT untuk kode dokter {{ $visit->kd_dokter }}"
                                    class="inline-flex min-h-6 min-w-10 cursor-pointer items-center justify-center rounded-md border border-current/25 px-2 text-compact-table font-semibold tabular-nums text-inherit hover:bg-current/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current">
                                    {{ $visit->kd_dokter }}
                                </a>
                            @elseif ($visit->kd_dokter)
                                <span class="inline-flex min-h-6 min-w-10 items-center justify-center rounded-md px-2 text-compact-table font-[550] tabular-nums">{{ $visit->kd_dokter }}</span>
                            @else
                                —
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $visit->nm_dokter ?? '—' }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($canViewBilling && $visit->no_rkm_medis && preg_match('/\A[0-9]{4}\/[0-9]{2}\/[0-9]{2}\/[0-9]{6}\z/', $visit->no_rawat))
                                <a href="{{ route('rawat-jalan.billing', ['tab' => 'tagihan', 'visit' => $visit->no_rawat]) }}"
                                    aria-label="Buka billing untuk No. RM {{ $visit->no_rkm_medis }}"
                                    class="inline-flex min-h-6 cursor-pointer items-center justify-center rounded-md border border-current/25 px-2 text-compact-table font-semibold tabular-nums text-inherit hover:bg-current/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current">
                                    {{ $visit->no_rkm_medis }}
                                </a>
                            @else
                                {{ $visit->no_rkm_medis ?? '—' }}
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <span class="font-[550]">{{ $visit->nm_pasien ?? '—' }}</span>
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap tabular-nums">{{ $visit->no_rawat }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->sumber ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->nm_poli ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->png_jawab ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->stts ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->status_bayar ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ filled($visit->peserta_prolanis) ? $visit->peserta_prolanis : '—' }}</flux:table.cell>
                        <flux:table.cell>{{ filled($visit->peserta_prb) ? $visit->peserta_prb : '—' }}</flux:table.cell>
                        <flux:table.cell align="end" sticky :class="$rowBackground ?: 'bg-white dark:bg-zinc-900'">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button type="button" size="xs" variant="ghost" icon="ellipsis-horizontal" aria-label="Aksi kunjungan {{ $visit->no_rawat }}" class="size-6! text-inherit! hover:bg-current/10! enabled:cursor-pointer" />
                                <flux:menu>
                                    @can('view-khanza-cppt')
                                        <flux:menu.item icon="pencil-square" wire:click="openVisitStatus(@js($visit->no_rawat))" class="cursor-pointer">Set Status</flux:menu.item>
                                        <flux:menu.item icon="x-circle" variant="danger" wire:click="openQueueCancellation(@js($visit->no_rawat))" class="cursor-pointer">Batalkan antrean BPJS</flux:menu.item>
                                    @endcan
                                    <flux:menu.item icon="building-office-2" disabled>Kamar Inap</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell :colspan="$canCallQueue ? 14 : 13" class="py-5">{{ $online ? 'Tidak ada kunjungan online yang sesuai dengan filter.' : 'Tidak ada kunjungan rawat jalan yang sesuai dengan filter.' }}</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @endif
    <flux:modal name="outpatient-cancel-antrol" class="w-full max-w-sm" aria-labelledby="outpatient-cancel-antrol-heading">
        @if ($cancelSelection !== null)
            <form wire:submit="confirmQueueCancellation" class="compact-form space-y-4">
                <div>
                    <flux:heading id="outpatient-cancel-antrol-heading">Konfirmasi pembatalan antrean BPJS</flux:heading>
                    <flux:text class="mt-1">{{ $cancelSelection['patient'] ?? 'Pasien' }} · {{ $cancelSelection['number'] }}</flux:text>
                </div>
                <flux:textarea label="Alasan pembatalan" wire:model="cancellationReason" rows="2" maxlength="255" required autofocus />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button type="button" size="sm" class="enabled:cursor-pointer">Kembali</flux:button></flux:modal.close>
                    <flux:button type="submit" size="sm" variant="danger" icon="x-circle" wire:loading.attr="disabled"
                        wire:target="confirmQueueCancellation" class="enabled:cursor-pointer">Ya, batalkan antrean</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
    <flux:modal name="outpatient-visit-status" class="w-full max-w-sm" aria-labelledby="outpatient-visit-status-heading">
        @if ($statusSelection !== null)
            <form wire:submit="saveVisitStatus" class="compact-form space-y-4">
                <div>
                    <flux:heading id="outpatient-visit-status-heading">Set Status Kunjungan</flux:heading>
                    <flux:text class="mt-1">{{ $statusSelection['patient'] ?? 'Pasien' }} · {{ $statusSelection['number'] }}</flux:text>
                </div>
                <div class="rounded-md border border-workspace-line bg-workspace-stripe px-3 py-2 text-sm dark:border-zinc-700 dark:bg-zinc-800">
                    Status saat ini <strong class="ms-1">{{ $statusSelection['status'] }}</strong>
                </div>
                <flux:select label="Status baru" wire:model.live="visitStatus" autofocus>
                    @foreach ($this->visitStatuses as $status)
                        <flux:select.option :value="$status">{{ $status }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button type="button" size="sm" class="enabled:cursor-pointer">Batal</flux:button></flux:modal.close>
                    <flux:button type="submit" size="sm" variant="primary" icon="check" :disabled="$visitStatus === $statusSelection['status']"
                        wire:loading.attr="disabled" wire:target="saveVisitStatus" class="enabled:cursor-pointer">Simpan Status</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
    @endif
    @if ($canCallQueue)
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
    @endif
</section>
