
@php($title = $visitReport ? 'Kunjungan PCare' : ($monitoring ? 'Monitoring Bridging PCare' : ($serviceTime ? 'Waktu Layanan Poli' : 'Waktu Tunggu PCare')))
@php($stages = ['queue_taken' => 'Ambil Antrean', 'queue_called' => 'Panggil', 'pcare_registered' => 'Pendaftaran', 'pcare_served' => 'Pelayanan'])

<section aria-label="{{ $title }}" class="visit-list-panel"
    x-data="{
        waitTime(taken, called) {
            if (!taken || !called) return '—';
            const asDate = value => Date.parse(value.replace(' ', 'T') + '+07:00');
            const seconds = Math.floor((asDate(called) - asDate(taken)) / 1000);
            if (!Number.isFinite(seconds) || seconds < 0) return '—';
            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor((seconds % 3600) / 60);
            return [hours ? hours + ' jam' : '', minutes ? minutes + ' menit' : '', seconds % 60 + ' detik'].filter(Boolean).join(' ');
        },
    }">
    @if ($monitoring)
        <header class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-workspace-line bg-white px-4 py-2.5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center gap-2.5">
                <span class="grid size-8 place-items-center rounded-lg bg-teal-50 text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                    <flux:icon.presentation-chart-bar aria-hidden="true" class="size-4" />
                </span>
                <h1 class="text-sm font-semibold text-workspace-heading dark:text-zinc-100">{{ $title }}</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($visitReport)
                    <flux:select wire:model.live="filterCareType" size="sm" aria-label="Jenis Perawatan" class="w-auto!">
                        <flux:select.option value="">Semua jenis perawatan</flux:select.option>
                        @foreach ($this->careTypeOptions as $careType)
                            <flux:select.option :value="$careType">{{ $careType }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:dropdown>
                        <flux:button type="button" size="xs" icon:trailing="chevron-down" class="enabled:cursor-pointer">Jenis kunjungan ({{ count($selectedVisitTypes) }})</flux:button>
                        <flux:menu>
                            <flux:menu.checkbox.group wire:model.live="selectedVisitTypes">
                                @foreach ($this->visitTypes as $table => $label)
                                    <flux:menu.checkbox :value="$table">{{ $label }}</flux:menu.checkbox>
                                @endforeach
                            </flux:menu.checkbox.group>
                        </flux:menu>
                    </flux:dropdown>
                @endif
                <flux:button type="button" size="xs" icon="arrow-path" wire:click="$refresh" class="enabled:cursor-pointer">Muat ulang</flux:button>
            </div>
        </header>
    @endif
    <div class="visit-list-toolbar">
        <x-visit-filters :options="$this->visitFilterOptions" :payers="$this->payerOptions" :label="'Filter '.$title" />
    </div>

    @php($visits = $this->visits)
    @if ($visits === null)
        <flux:text role="status" class="p-3">Data {{ $title }} sementara tidak dapat dimuat.</flux:text>
    @else
        <flux:table :aria-label="'Daftar '.$title"
            class="compact-table striped-table table-auto! whitespace-nowrap [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5"
            container:class="visit-table-container">
            <flux:table.columns sticky>
                <flux:table.column>No. Registrasi</flux:table.column>
                <flux:table.column>No. Rekam Medis</flux:table.column>
                <flux:table.column>Nama Pasien</flux:table.column>
                <flux:table.column>No. Rawat</flux:table.column>
                <flux:table.column>Tgl. Reg</flux:table.column>
                @if ($visitReport)
                    <flux:table.column>No. Peserta</flux:table.column>
                    <flux:table.column>No. Kunjungan</flux:table.column>
                    <flux:table.column>Jenis Kunjungan</flux:table.column>
                    <flux:table.column>Jenis Perawatan</flux:table.column>
                @elseif ($monitoring)
                    @foreach ($stages as $stage)
                        <flux:table.column>{{ $stage }}</flux:table.column>
                    @endforeach
                @elseif ($serviceTime)
                    <flux:table.column>Jam Panggil</flux:table.column>
                    <flux:table.column>Jam Kunjungan</flux:table.column>
                    <flux:table.column>Status Panggilan</flux:table.column>
                    <flux:table.column>Waktu Layanan</flux:table.column>
                @else
                <flux:table.column>Jam Ambil Antrean</flux:table.column>
                <flux:table.column>Jam Panggil</flux:table.column>
                <flux:table.column>Status Panggilan</flux:table.column>
                <flux:table.column>Waktu Payload (ms)</flux:table.column>
                <flux:table.column>Waktu Tunggu</flux:table.column>
                @endif
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($visits as $visit)
                    @php($called = $visit->waktu_hadir ?? $visit->waktu_tidak_hadir ?? null)
                    <flux:table.row wire:key="pcare-wait-{{ $visit->no_rawat }}">
                        <flux:table.cell>{{ $visit->no_reg }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->no_rkm_medis }}</flux:table.cell>
                        <flux:table.cell><span class="font-[550] text-workspace-heading dark:text-slate-200">{{ $visit->nm_pasien ?? '—' }}</span></flux:table.cell>
                        <flux:table.cell>{{ $visit->no_rawat }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->tgl_registrasi }}</flux:table.cell>
                        @if ($visitReport)
                            <flux:table.cell>{{ $visit->participant_number ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->pcare_visit_number ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->visit_type }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->care_type ?? '—' }}</flux:table.cell>
                        @elseif ($monitoring)
                            @foreach ($stages as $key => $stage)
                                @php($recorded = $visit->{$key})
                                <flux:table.cell>
                                    <span @class([
                                        'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 font-medium',
                                        'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' => (bool) $recorded,
                                        'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-800 dark:bg-rose-950 dark:text-rose-200' => $recorded !== null && ! $recorded,
                                        'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200' => $recorded === null,
                                    ])>
                                        <span class="sr-only">{{ $stage }}: </span>
                                        @if ($recorded)
                                            <flux:icon.check-circle aria-hidden="true" class="size-3.5" /> Tercatat
                                        @elseif ($recorded !== null)
                                            <flux:icon.x-circle aria-hidden="true" class="size-3.5" /> Belum
                                        @else
                                            <flux:icon.question-mark-circle aria-hidden="true" class="size-3.5" /> Tidak tersedia
                                        @endif
                                    </span>
                                </flux:table.cell>
                            @endforeach
                        @elseif ($serviceTime)
                            <flux:table.cell>{{ $called ? substr($called, 11, 8) : '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->served_at ? substr($visit->served_at, 11, 8) : '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->waktu_hadir ? 'Hadir' : ($visit->waktu_tidak_hadir ? 'Tidak Hadir' : '—') }}</flux:table.cell>
                            <flux:table.cell><span x-text="waitTime(@js($called), @js($visit->served_at))">—</span></flux:table.cell>
                        @else
                        <flux:table.cell>{{ $visit->taken_at ? substr($visit->taken_at, 11, 8) : '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $called ? substr($called, 11, 8) : '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->waktu_hadir ? 'Hadir' : ($visit->waktu_tidak_hadir ? 'Tidak Hadir' : '—') }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->waktu_payload ?? '—' }}</flux:table.cell>
                        <flux:table.cell><span x-text="waitTime(@js($visit->taken_at), @js($called))">—</span></flux:table.cell>
                        @endif
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell :colspan="$visitReport || $monitoring || $serviceTime ? 9 : 10" class="py-5">Tidak ada kunjungan yang sesuai dengan filter.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @endif
</section>
