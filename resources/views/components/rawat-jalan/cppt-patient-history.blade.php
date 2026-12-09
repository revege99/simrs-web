<flux:modal name="cppt-patient-history" wire:close="closePatientHistory" :closable="false"
    aria-labelledby="cppt-patient-history-heading" class="h-[42rem] max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-6xl! overflow-hidden! p-0!">
    @if ($patientHistoryOpen)
        @php($history = $this->patientHistory)
        @php($summary = $this->patientHistorySummary)
        <div class="flex h-full min-h-0 flex-col">
            <header class="shrink-0 border-b border-workspace-line bg-workspace-stripe/35 px-4 pt-3 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 lg:grid-cols-[minmax(0,1fr)_auto_auto]">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                            <flux:icon.user-circle aria-hidden="true" class="size-6" />
                        </span>
                        <div class="min-w-0">
                            <flux:heading id="cppt-patient-history-heading">Riwayat Kunjungan</flux:heading>
                            <p class="wrap-anywhere text-xs text-workspace-secondary dark:text-zinc-300">{{ $visit->nm_pasien }} · No. RM {{ $visit->no_rkm_medis }}</p>
                        </div>
                    </div>
                    <dl class="order-last col-span-2 grid grid-cols-3 gap-1.5 lg:order-none lg:col-span-1 lg:gap-2">
                        @foreach ([
                            ['Total Kunjungan', $summary === null ? '—' : $summary->total.' kali', 'calendar-days'],
                            ['Kunjungan Terakhir', $summary?->latest_date ? \Carbon\CarbonImmutable::parse($summary->latest_date)->locale('id')->translatedFormat('d M Y') : '—', 'calendar'],
                            ['Jenis Layanan', 'Rawat Jalan', 'heart'],
                        ] as [$label, $value, $icon])
                            <div class="flex min-w-0 items-center gap-2 rounded-lg border border-teal-100 bg-teal-50/75 px-2 py-1.5 dark:border-teal-900 dark:bg-teal-950/45">
                                <flux:icon :name="$icon" aria-hidden="true" class="hidden size-4 shrink-0 text-teal-700 sm:block dark:text-teal-300" />
                                <div class="min-w-0">
                                    <dt class="text-[10px] leading-tight text-workspace-secondary dark:text-zinc-300">{{ $label }}</dt>
                                    <dd class="mt-0.5 text-xs font-semibold leading-tight text-workspace-heading dark:text-zinc-100">{{ $value }}</dd>
                                </div>
                            </div>
                        @endforeach
                    </dl>
                    <flux:modal.close>
                        <flux:button type="button" size="sm" variant="ghost" icon="x-mark" aria-label="Tutup riwayat kunjungan" class="rounded-full! enabled:cursor-pointer" />
                    </flux:modal.close>
                </div>
                <div role="group" aria-label="Jenis riwayat" class="mt-2 flex flex-wrap gap-1 pb-2">
                    @foreach (['kunjungan' => ['Kunjungan', 'calendar-days'], 'soap' => ['SOAP', 'clipboard-document-list'], 'perawatan' => ['Perawatan', 'heart']] as $tab => [$label, $icon])
                        <button type="button" wire:click="showPatientHistoryTab('{{ $tab }}')" aria-pressed="{{ $patientHistoryTab === $tab ? 'true' : 'false' }}"
                            @class([
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold focus-visible:outline-2 focus-visible:outline-teal-600',
                                'bg-teal-700 text-white shadow-sm dark:bg-teal-800' => $patientHistoryTab === $tab,
                                'text-workspace-secondary hover:bg-workspace-stripe dark:text-zinc-300 dark:hover:bg-zinc-800' => $patientHistoryTab !== $tab,
                            ])>
                            <flux:icon :name="$icon" aria-hidden="true" class="size-4" />
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </header>

            @if ($patientHistoryTab === 'perawatan')
                <div class="shrink-0 border-b border-workspace-line bg-workspace-stripe/60 px-4 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-800/60">
                    <span class="text-workspace-secondary dark:text-zinc-300">No. Rawat</span>
                    <strong class="ml-2 tabular-nums">{{ $patientHistoryVisit }}</strong>
                </div>
            @endif

            <div wire:key="cppt-history-panel-{{ $patientHistoryTab }}-{{ $patientHistoryVisit }}" class="min-h-0 flex-1 overflow-auto overscroll-contain">
                @if ($patientHistoryTab === 'soap')
                    @php($visits = $this->soapVisits)
                    <div class="space-y-2 p-4">
                        @forelse ($visits ?? [] as $historyVisit)
                            @php($expanded = $openSoapVisit === $historyVisit->no_rawat)
                            @php($panelId = 'cppt-soap-'.str_replace('/', '-', $historyVisit->no_rawat))
                            <article wire:key="{{ $panelId }}" class="overflow-hidden rounded-lg border border-workspace-line dark:border-zinc-700">
                                <button type="button" wire:click="toggleSoapVisit(@js($historyVisit->no_rawat))"
                                    aria-expanded="{{ $expanded ? 'true' : 'false' }}" aria-controls="{{ $panelId }}"
                                    @class([
                                        'flex w-full cursor-pointer flex-wrap items-center gap-x-4 gap-y-1 px-3 py-2 text-left text-compact-table font-normal hover:bg-teal-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-teal-600 dark:hover:bg-teal-950',
                                        'bg-sky-50 dark:bg-sky-950/50' => $expanded,
                                        'bg-teal-50 dark:bg-teal-950/35' => ! $expanded && $historyVisit->no_rawat === $visitNumber,
                                        'bg-workspace-stripe/60 dark:bg-zinc-800/60' => ! $expanded && $historyVisit->no_rawat !== $visitNumber,
                                    ])>
                                    <span class="inline-flex min-w-24 items-center gap-2 tabular-nums">
                                        <flux:icon.calendar-days aria-hidden="true" class="size-3.5 text-workspace-secondary dark:text-zinc-300" />
                                        {{ $historyVisit->tgl_registrasi ?: '—' }}
                                    </span>
                                    <span class="inline-flex min-w-36 items-center gap-2 tabular-nums">
                                        <flux:icon.document-text aria-hidden="true" class="size-3.5 text-workspace-secondary dark:text-zinc-300" />
                                        {{ $historyVisit->no_rawat }}
                                    </span>
                                    <span class="inline-flex items-center gap-2">
                                        <flux:icon.computer-desktop aria-hidden="true" class="size-3.5 text-workspace-secondary dark:text-zinc-300" />
                                        {{ $historyVisit->nm_poli ?? '—' }}
                                    </span>
                                    <span class="rounded-full bg-teal-100 px-2 py-0.5 text-[10px] font-medium text-teal-900 dark:bg-teal-900/70 dark:text-teal-100">{{ $historyVisit->status_lanjut }}</span>
                                    <flux:icon.chevron-down aria-hidden="true" @class(['ms-auto size-4 shrink-0', 'rotate-180' => $expanded]) />
                                </button>
                                <div id="{{ $panelId }}" @if (! $expanded) hidden @endif>
                                    @if ($expanded)
                                        @if ($history === null)
                                            <p role="status" class="p-3 text-compact-table">Catatan SOAP sementara tidak dapat dimuat.</p>
                                        @elseif ($history->isEmpty())
                                            <p role="status" class="p-3 text-compact-table">Belum ada catatan SOAP untuk kunjungan ini.</p>
                                        @else
                                            <div class="space-y-2 p-3">
                                                @foreach ($history as $exam)
                                                    <article class="space-y-2">
                                                        <header class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-teal-50 px-3 py-1.5 text-compact-table text-teal-950 dark:bg-teal-950/55 dark:text-teal-100">
                                                            <span class="inline-flex items-center gap-2 font-medium tabular-nums">
                                                                <flux:icon.clock aria-hidden="true" class="size-3.5" />
                                                                {{ $exam->tgl_perawatan }} · {{ $exam->jam_rawat }}
                                                            </span>
                                                            <span class="inline-flex items-center gap-2 font-medium">
                                                                <flux:icon.user-circle aria-hidden="true" class="size-3.5" />
                                                                {{ $exam->examiner_name ?? $exam->nip }}
                                                            </span>
                                                        </header>
                                                        <dl class="grid gap-2 text-compact-table sm:grid-cols-2 lg:grid-cols-3">
                                                            @foreach (['Subjek' => ['keluhan', 'clipboard-document'], 'Objek' => ['pemeriksaan', 'heart'], 'Assessment' => ['penilaian', 'plus-circle'], 'Plan' => ['rtl', 'paper-clip'], 'Instruksi' => ['instruksi', 'document-text'], 'Evaluasi' => ['evaluasi', 'chart-bar']] as $label => [$field, $icon])
                                                                <div class="grid min-w-0 grid-cols-[1.5rem_minmax(0,1fr)] items-start gap-x-2 rounded-lg border border-workspace-line/75 bg-workspace-stripe/30 px-2 py-2 dark:border-zinc-800 dark:bg-zinc-800/40">
                                                                    <span aria-hidden="true" class="row-span-2 grid size-6 place-items-center rounded-md bg-teal-50 text-teal-700 dark:bg-teal-950 dark:text-teal-200">
                                                                        <flux:icon :name="$icon" class="size-3.5" />
                                                                    </span>
                                                                    <dt class="font-semibold text-workspace-heading dark:text-zinc-100">{{ $label }}</dt>
                                                                    <dd class="mt-0.5 whitespace-pre-wrap wrap-anywhere font-normal">{{ trim((string) $exam->{$field}) ?: '—' }}</dd>
                                                                </div>
                                                            @endforeach
                                                        </dl>
                                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-teal-50/80 px-2 py-1.5 text-compact-table dark:bg-teal-950/45">
                                                            <flux:icon.heart aria-hidden="true" class="size-4 text-teal-700 dark:text-teal-300" />
                                                            @foreach (['Suhu (°C)' => 'suhu_tubuh', 'Tensi (mmHg)' => 'tensi', 'Nadi (x/menit)' => 'nadi', 'RR (x/menit)' => 'respirasi', 'TB (cm)' => 'tinggi', 'BB (kg)' => 'berat', 'SpO₂ (%)' => 'spo2', 'GCS' => 'gcs', 'LP (cm)' => 'lingkar_perut', 'Kesadaran' => 'kesadaran', 'Alergi' => 'alergi'] as $label => $field)
                                                                @if (filled($exam->{$field} ?? null))
                                                                    <span><span class="text-workspace-secondary dark:text-zinc-300">{{ $label }}</span> {{ $exam->{$field} }}</span>
                                                                @endif
                                                            @endforeach
                                                        </div>
                                                    </article>
                                                @endforeach
                                            </div>
                                            @if ($history->hasPages())
                                                <flux:pagination :paginator="$history" class="px-3 py-2" />
                                            @endif
                                        @endif
                                    @endif
                                </div>
                            </article>
                        @empty
                            <p role="status" class="py-2 text-compact-table">{{ $visits === null ? 'Riwayat Khanza sementara tidak dapat dimuat.' : 'Belum ada riwayat kunjungan.' }}</p>
                        @endforelse
                    </div>
                @elseif ($history === null)
                    <p role="status" class="px-4 py-5 text-xs">Riwayat Khanza sementara tidak dapat dimuat.</p>
                @elseif ($history->isEmpty())
                    <p role="status" class="px-4 py-5 text-xs">Belum ada catatan untuk tampilan ini.</p>
                @else
                    <flux:table class="compact-table striped-table">
                        <flux:table.columns sticky>
                            @foreach ($patientHistoryTab === 'kunjungan' ? ['Tanggal', 'No. Rawat', 'Jenis', 'Poli', 'Status'] : ['Tanggal', 'Jam', 'Tindakan', 'Pelaksana'] as $label)
                                <flux:table.column>{{ $label }}</flux:table.column>
                            @endforeach
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($history as $record)
                                <flux:table.row>
                                    @if ($patientHistoryTab === 'kunjungan')
                                        <flux:table.cell>{{ $record->tgl_registrasi }}</flux:table.cell>
                                        <flux:table.cell>{{ $record->no_rawat }}</flux:table.cell>
                                        <flux:table.cell>{{ ['Ralan' => 'Rawat Jalan', 'Ranap' => 'Rawat Inap'][$record->status_lanjut] ?? $record->status_lanjut }}</flux:table.cell>
                                        <flux:table.cell>{{ $record->nm_poli ?? '—' }}</flux:table.cell>
                                        <flux:table.cell>{{ $record->stts }}</flux:table.cell>
                                    @else
                                        <flux:table.cell>{{ $record->tgl_perawatan }}</flux:table.cell>
                                        <flux:table.cell>{{ $record->jam_rawat }}</flux:table.cell>
                                        <flux:table.cell>{{ $record->nm_perawatan ?? $record->kd_jenis_prw }}</flux:table.cell>
                                        <flux:table.cell>{{ $record->provider_type }}</flux:table.cell>
                                    @endif
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif
            </div>
            @if ($patientHistoryTab === 'soap')
                <form wire:submit="applySoapVisitLimit" aria-label="Filter riwayat SOAP"
                    class="compact-form flex shrink-0 items-center justify-end gap-2 border-t border-workspace-line bg-white px-4 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:select wire:model="soapVisitLimit" aria-label="Jumlah riwayat terakhir" class="w-auto!">
                        @foreach ([5, 10, 20, 40] as $limit)
                            <flux:select.option :value="$limit">{{ $limit }} riwayat terakhir</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button type="submit" size="xs" icon="check" aria-label="Terapkan jumlah riwayat" title="Terapkan jumlah riwayat"
                        class="size-[30px]! enabled:cursor-pointer" />
                </form>
            @elseif ($history?->hasPages())
                <flux:pagination :paginator="$history" class="shrink-0 border-t border-workspace-line px-4 py-2 dark:border-zinc-700" />
            @endif
        </div>
    @endif
</flux:modal>
