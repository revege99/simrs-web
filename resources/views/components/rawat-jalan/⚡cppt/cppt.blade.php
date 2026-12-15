<x-jakarta-clock time="examTime" running="clockRunning" class="flex h-[calc(100dvh-4rem)] min-w-0 flex-col gap-2 overflow-hidden px-[13px] pt-2 sm:px-[21px] print:h-auto print:overflow-visible">
    @php($visit = $this->visit)
    @php($fields = $this->fields)
    @php($isBridgePage = in_array($section, ['bridging', 'icare'], true))
    @php($dictationConfig = [
        'provider' => config('simrs.dictation.provider'),
        'language' => config('simrs.dictation.language'),
        'allowOnline' => app()->environment('local', 'testing', 'staging'),
    ])

    <div class="flex min-h-0 flex-1 flex-col gap-2 md:flex-row">
        <aside class="shrink-0 overflow-x-auto rounded-xl border border-workspace-line bg-teal-50/40 p-2 md:w-44 dark:border-zinc-800 dark:bg-zinc-900 print:hidden">
            <nav aria-label="Menu CPPT" class="flex w-max min-w-full flex-nowrap items-center gap-1 whitespace-nowrap md:w-full md:flex-col md:items-stretch">
                <flux:button type="button" size="sm" variant="ghost" icon="clock" wire:click="openPatientHistory"
                    class="shrink-0 justify-start! whitespace-nowrap text-xs! enabled:cursor-pointer md:w-full">Riwayat Kunjungan</flux:button>
                @foreach ($fields['sections'] as $key => [$label, $icon])
                    @continue($key === 'icare' && auth()->user()->khanza_doctor_code === null)
                    <a href="{{ route('rawat-jalan.cppt', ['section' => $key, 'visit' => $visitNumber]) }}"
                        @if ($section === $key) aria-current="page" @endif
                        @class([
                            'flex shrink-0 cursor-pointer items-center gap-2 whitespace-nowrap rounded-md px-2.5 py-2 text-xs font-[550] focus-visible:outline-2 focus-visible:outline-blue-500',
                            'bg-teal-50 font-semibold text-teal-900 ring-1 ring-inset ring-teal-200 dark:bg-teal-950 dark:text-teal-100 dark:ring-teal-800' => $section === $key,
                            'text-slate-700 hover:bg-slate-100 dark:text-zinc-300 dark:hover:bg-zinc-800' => $section !== $key,
                        ])>
                        <flux:icon :name="$icon" aria-hidden="true" class="size-4 shrink-0" />
                        {{ $label }}
                    </a>
                @endforeach
                <flux:dropdown position="bottom" align="start">
                    <flux:button type="button" size="sm" variant="ghost" icon="document-text" icon:trailing="chevron-down"
                        class="shrink-0 justify-start! whitespace-nowrap text-xs! enabled:cursor-pointer md:w-full">Surat-surat</flux:button>
                    <flux:menu>
                        <flux:menu.item icon="printer" :href="route('rawat-jalan.cppt', ['section' => 'bridging', 'visit' => $visitNumber]).'#cppt-referral-history'">Rujukan</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </nav>
        </aside>

        <section aria-label="{{ $fields['sections'][$section][0] }}" class="visit-list-panel print:overflow-visible"
            @if ($section === 'resep' && config('simrs.dictation.enabled')) x-data="cpptDictation(@js($dictationConfig))" @endif>
            <header aria-label="Identitas kunjungan" class="compact-form shrink-0 border-b border-workspace-line bg-teal-50/50 px-3 py-2 dark:border-zinc-800 dark:bg-teal-950/25">
                <div class="grid grid-cols-2 gap-x-3 gap-y-2 text-compact-table font-[550] text-workspace-secondary sm:flex sm:flex-wrap sm:items-center dark:text-zinc-300">
                    @if ($section !== 'bridging')
                        <div class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2">
                            <label for="cppt-visit-number" class="whitespace-nowrap">No. Rawat</label>
                            <flux:input id="cppt-visit-number" :value="$visitNumber" class="w-full! min-w-0 sm:w-36!" readonly />
                        </div>
                    @endif
                    <div class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2">
                        <label for="cppt-medical-record" class="whitespace-nowrap">No. RM</label>
                        <flux:input id="cppt-medical-record" :value="$visit->no_rkm_medis ?? ''" class="w-full! min-w-0 sm:w-24!" readonly />
                    </div>
                    <div @class(['col-span-full flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2', 'order-first' => $section === 'bridging'])>
                        <label for="cppt-patient-name" class="whitespace-nowrap">Nama Pasien</label>
                        <flux:input id="cppt-patient-name" :value="$visit->nm_pasien ?? ''" class="w-full! min-w-0 sm:w-44!" readonly />
                    </div>
                    @if ($section === 'bridging')
                        <div class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2">
                            <label for="cppt-participant-number" class="whitespace-nowrap">No. Peserta</label>
                            <flux:input id="cppt-participant-number" :value="$visit->no_peserta ?? ''" class="w-full! min-w-0 sm:w-32!" readonly />
                        </div>
                    @elseif (! $isBridgePage)
                    <div class="col-span-full grid min-w-0 grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] items-center gap-x-2 gap-y-1 sm:flex sm:flex-wrap sm:gap-2">
                        <label for="cppt-date" class="col-span-full">Tgl. Pemeriksaan</label>
                        <flux:input id="cppt-date" type="date" wire:model.live.change="examDate" class="w-full! min-w-0 sm:w-[8.25rem]!" />
                        <flux:input aria-label="Jam pemeriksaan" type="time" step="1" wire:model="examTime" x-bind:readonly="$wire.clockRunning" class="w-full! min-w-0 sm:w-28!" />
                        <flux:checkbox aria-label="Jalankan jam pemeriksaan otomatis" title="Jalankan jam pemeriksaan otomatis" wire:model="clockRunning" class="mt-0!" />
                    </div>
                    @endif
                </div>
                @unless ($isBridgePage)
                    <flux:error name="examDate" />
                    <flux:error name="examTime" />
                @endunless
            </header>

            @if (in_array($section, ['diagnosa', 'resep'], true))
            <div class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-2 border-b border-workspace-line px-3 py-2 dark:border-zinc-800 print:hidden">
                <div role="group" class="inline-flex shrink-0 items-center gap-0.5 rounded-lg border border-workspace-line bg-workspace-stripe p-0.5 dark:border-zinc-700 dark:bg-zinc-800" aria-label="Tampilan {{ $fields['sections'][$section][0] }}">
                    @foreach (['input' => 'Input', 'data' => 'Data'] as $key => $label)
                    <button type="button" wire:click="showTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}"
                        @class([
                            'inline-flex h-6 min-w-16 cursor-pointer items-center justify-center gap-1.5 rounded-md px-2 text-compact-table font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600',
                            'workspace-active shadow-sm' => $tab === $key,
                            'text-workspace-secondary hover:bg-white hover:text-workspace-heading dark:text-zinc-300 dark:hover:bg-zinc-700' => $tab !== $key,
                        ])>
                        <flux:icon :icon="$key === 'input' ? 'pencil-square' : 'list-bullet'" class="size-3.5" />
                        {{ $label }}
                    </button>
                    @endforeach
                </div>
                @if ($section === 'resep' && $tab === 'input')
                    <form wire:submit="generatePrescriptionNumber" aria-label="Penomoran resep" class="compact-form ms-auto flex min-w-0 flex-wrap items-center justify-end gap-2">
                        <label for="cppt-prescription-number" class="text-compact-table font-[550] text-workspace-secondary dark:text-zinc-300">No. Resep</label>
                        <flux:input id="cppt-prescription-number" :value="$prescriptionNumber ?? ''" class="w-32!" readonly />
                        <flux:button type="submit" size="sm" class="h-[30px]! text-xs! enabled:cursor-pointer">Generate No. Resep</flux:button>
                        <flux:error name="prescriptionNumber" />
                    </form>
                @endif
            </div>
            @endif

            <div class="min-h-0 flex-1 overflow-auto overscroll-contain p-3 sm:p-4 print:overflow-visible">
                @if (in_array($section, ['diagnosa', 'resep'], true))
                    <div x-show="$wire.tab === 'input'" class="space-y-4">
                        @if ($section === 'resep' && ! $this->canSaveSection)
                            <p class="text-xs text-slate-600 dark:text-zinc-300">Masuk dengan akun dokter Khanza yang menangani kunjungan ini untuk menyimpan resep.</p>
                        @endif
                        @error('catalog')
                            <p role="alert" class="text-xs text-rose-700 dark:text-rose-300">{{ $message }}</p>
                        @enderror
                        <x-cppt-catalog-picker :type="$section === 'diagnosa' ? 'diagnoses' : 'medicines'"
                            :stock="$section === 'resep' ? $this->prescriptionStock : ['depot' => null, 'items' => []]" />
                    </div>

                    @if ($tab === 'data')
                        @php($diagnoses = $section === 'diagnosa')
                        <flux:table class="compact-table striped-table table-auto! [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
                            <flux:table.columns>
                                <flux:table.column class="w-8 print:hidden"><span class="sr-only">Pilih</span></flux:table.column>
                                @foreach ($diagnoses ? ['Prioritas', 'Kode', 'Diagnosa', 'Status'] : ['No. Resep', 'Tanggal', 'Jam', 'Kode', 'Obat', 'Qty', 'Aturan Pakai'] as $heading)
                                    <flux:table.column>{{ $heading }}</flux:table.column>
                                @endforeach
                            </flux:table.columns>
                            <flux:table.rows>
                                @forelse ($this->catalogRecords as $record)
                                    @php($key = $diagnoses ? $record->kd_penyakit : $record->no_resep.'|'.$record->kode_brng)
                                    @php($validated = ! $diagnoses && ! in_array($record->tgl_perawatan, [null, '0000-00-00'], true))
                                    @php($selectable = $this->canSaveSection && ($diagnoses || (
                                        filled($record->kode_brng)
                                        && $record->kd_dokter === auth()->user()->khanza_doctor_code
                                        && ! $validated
                                        && in_array($record->tgl_penyerahan, [null, '0000-00-00'], true)
                                    )))
                                    <flux:table.row wire:key="cppt-catalog-record-{{ $key }}">
                                        <flux:table.cell class="print:hidden">
                                            <input type="checkbox" wire:model="selectedRecords" value="{{ $key }}"
                                                aria-label="{{ $diagnoses ? 'Pilih diagnosa '.$key : 'Pilih obat '.($record->nama_brng ?? $record->kode_brng ?? '—').' dari resep '.$record->no_resep }}"
                                                @disabled(! $selectable) class="size-4 cursor-pointer align-middle accent-slate-800 disabled:cursor-default">
                                        </flux:table.cell>
                                        @foreach ($diagnoses ? [$record->prioritas, $record->kd_penyakit, $record->nm_penyakit, $record->status_penyakit] : [$record->no_resep, $record->tgl_peresepan, $record->jam_peresepan, $record->kode_brng, $record->nama_brng, $record->jml, $record->aturan_pakai] as $value)
                                            <flux:table.cell>
                                                {{ $value ?? '—' }}
                                                @if ($loop->first && $validated)
                                                    <span class="ms-1 rounded bg-emerald-50 px-1.5 py-0.5 font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">Divalidasi Farmasi</span>
                                                @endif
                                            </flux:table.cell>
                                        @endforeach
                                    </flux:table.row>
                                @empty
                                    <flux:table.row>
                                        <flux:table.cell :colspan="$diagnoses ? 5 : 8">Belum ada data untuk kunjungan ini.</flux:table.cell>
                                    </flux:table.row>
                                @endforelse
                            </flux:table.rows>
                        </flux:table>
                    @endif
                @elseif ($section === 'bridging')
                    @include('components.rawat-jalan.cppt-bridging-history')
                @elseif ($section === 'icare')
                    @include('components.rawat-jalan.cppt-icare')
                @else
                    <div class="mb-2 flex flex-wrap items-center gap-2 print:hidden">
                        <h2 class="flex items-center gap-2 text-sm font-semibold text-workspace-heading dark:text-zinc-100">
                            <span class="grid size-7 place-items-center rounded-lg bg-teal-100 text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                                <flux:icon.clipboard-document-list aria-hidden="true" class="size-4" />
                            </span>
                            Pemeriksaan CPPT
                        </h2>
                        <div class="ms-auto flex max-w-full items-center gap-3">
                            <div class="min-w-0 [&>ol]:my-0 [&>ol]:pb-0 [&_li:not(:last-child)>span:last-child]:min-w-4">
                                @include('components.rawat-jalan.cppt-bridging-timeline', [
                                    'timelineLabel' => 'Tahapan antrean pemeriksaan',
                                    'stages' => $this->examinationQueueProgress,
                                ])
                            </div>
                            <livewire:rawat-jalan.queue :call-visit="$visitNumber" :key="'cppt-queue-call-'.$visitNumber" @cppt-queue-call-confirmed="$refresh" />
                        </div>
                    </div>
                    <form id="cppt-examination-form" wire:submit="{{ $editingExamination === null ? 'saveExamination' : 'updateExamination' }}"
                        class="compact-form space-y-4 print:hidden" wire:key="cppt-examination-form"
                        @if (config('simrs.dictation.enabled')) x-data="cpptDictation(@js($dictationConfig))" @endif
                        x-on:keydown.enter="
                            const field = $event.target;
                            if ($event.isComposing || field.closest('dialog') || !field.matches('input, select')) return;
                            $event.preventDefault();
                            const fields = [...$el.querySelectorAll('input:not([readonly]):not([type=hidden]), textarea:not([readonly]), select')]
                                .filter(input => !input.matches(':disabled') && !input.closest('dialog') && input.getClientRects().length);
                            const index = fields.indexOf(field);
                            if (index !== -1) fields[index + 1]?.focus();
                        "
                        x-on:cppt-examination-picked.window="$nextTick(() => { $el.scrollIntoView({ block: 'start' }); $el.querySelector('#cppt-note-keluhan')?.focus({ preventScroll: true }) })">
                        @if (! auth()->user()->khanza_admin && ! $this->canSaveSection)
                            <p class="text-xs text-slate-600 dark:text-zinc-300">Masuk dengan akun dokter atau perawat yang terhubung ke data pegawai Khanza untuk menyimpan pemeriksaan.</p>
                        @endif

                        @php($examLabel = 'flex shrink-0 items-center gap-1.5 text-compact-table font-[550] text-workspace-secondary dark:text-zinc-300')
                        @php($noteRow = 'grid min-w-0 items-start gap-1 sm:grid-cols-[5.5rem_minmax(0,1fr)] sm:gap-2')
                        @php($examPanel = 'min-w-0 space-y-1.5 rounded-xl border border-workspace-line bg-white p-2.5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900')
                        @php($noteIcons = ['keluhan' => 'chat-bubble-left', 'pemeriksaan' => 'clipboard-document-list', 'penilaian' => 'clipboard-document-check', 'rtl' => 'document-text', 'instruksi' => 'queue-list', 'evaluasi' => 'chart-bar'])
                        <div class="grid gap-2.5 xl:grid-cols-2">
                            <div class="{{ $examPanel }}">
                                <div class="flex items-center gap-2">
                                    <label for="cppt-examiner" class="{{ $examLabel }} w-[5.5rem]"><flux:icon.user-circle aria-hidden="true" class="size-3.5 text-teal-700 dark:text-teal-300" /> Pemeriksa</label>
                                    <flux:input id="cppt-examiner" :value="auth()->user()->khanza_admin ? $selectedExaminerName : (auth()->user()->khanza_staff_code ? auth()->user()->name : '')" class="min-w-0 max-w-64" readonly />
                                    @if (auth()->user()->khanza_admin)
                                        <flux:button type="button" size="xs" icon="paper-clip" aria-label="Pilih dokter pemeriksa"
                                            title="Pilih dokter pemeriksa" aria-haspopup="dialog" wire:click="openExaminerPicker" class="shrink-0 enabled:cursor-pointer" />
                                    @endif
                                </div>
                                @foreach (array_slice($fields['notes'], 0, 2, true) as $key => $label)
                                    <div class="{{ $noteRow }}" wire:key="cppt-note-{{ $key }}">
                                        <label for="cppt-note-{{ $key }}" class="{{ $examLabel }} pt-1.5">
                                            <flux:icon :name="$noteIcons[$key]" aria-hidden="true" class="size-3.5 text-teal-700 dark:text-teal-300" /> {{ $label }}
                                        </label>
                                        <div class="relative min-w-0">
                                            <flux:textarea id="cppt-note-{{ $key }}" rows="2" wire:model="notes.{{ $key }}" maxlength="2000" class="min-h-10! pe-9! py-1!" />
                                            <x-cppt-dictation-button :field="'cppt-note-'.$key" :label="$label" class="absolute end-1 top-1" />
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="{{ $examPanel }} xl:col-start-2 xl:row-span-2 xl:row-start-1">
                                @foreach (array_slice($fields['notes'], 2, null, true) as $key => $label)
                                    <div class="{{ $noteRow }}" wire:key="cppt-note-{{ $key }}">
                                        <label for="cppt-note-{{ $key }}" class="{{ $examLabel }} pt-1.5">
                                            <flux:icon :name="$noteIcons[$key]" aria-hidden="true" class="size-3.5 text-teal-700 dark:text-teal-300" /> {{ $label }}
                                        </label>
                                        <div class="relative min-w-0">
                                            <flux:textarea id="cppt-note-{{ $key }}" rows="2" wire:model="notes.{{ $key }}" maxlength="2000" class="min-h-10! pe-9! py-1!" />
                                            <x-cppt-dictation-button :field="'cppt-note-'.$key" :label="$label" class="absolute end-1 top-1" />
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="{{ $examPanel }} xl:col-start-1 xl:row-start-2">
                                <fieldset aria-labelledby="cppt-vitals-heading" class="grid min-w-0 grid-cols-1 gap-x-2 gap-y-1.5 rounded-lg bg-teal-50/55 px-2 py-1.5 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.25fr)] dark:bg-teal-950/25 [&_input[data-flux-control]]:sm:h-6! [&_select[data-flux-control]]:sm:h-6!">
                                    <div id="cppt-vitals-heading" class="col-span-full flex items-center gap-1.5 text-compact-table font-semibold text-teal-900 dark:text-teal-100">
                                        <flux:icon.heart aria-hidden="true" class="size-3.5" /> Tanda Vital
                                    </div>
                                    @foreach (array_diff_key($fields['vitals'], ['lingkar_perut' => true]) as $key => [$label, $limit])
                                        <div class="grid min-w-0 grid-cols-[5.5rem_minmax(0,1fr)_auto] items-center gap-1.5 sm:flex" wire:key="cppt-vital-{{ $key }}">
                                            <label for="cppt-vital-{{ $key }}" class="{{ $examLabel }} whitespace-nowrap">
                                                {{ match ($key) { 'berat' => 'Berat (kg)', 'tinggi' => 'TB (cm)', default => $label } }}
                                            </label>
                                            <flux:input id="cppt-vital-{{ $key }}" wire:model="vitals.{{ $key }}" :maxlength="$limit"
                                                :inputmode="in_array($key, ['tensi', 'gcs'], true) ? null : 'decimal'" class="w-full! min-w-0 sm:w-16!" />
                                            <x-cppt-dictation-button :field="'cppt-vital-'.$key" :label="$label"
                                                :kind="match ($key) { 'tensi' => 'ratio', 'gcs' => 'gcs', default => 'number' }" class="-ms-1" />
                                        </div>
                                    @endforeach
                                    <div class="grid min-w-0 grid-cols-[5.5rem_minmax(0,1fr)_auto] items-center gap-1.5 sm:flex">
                                        <label for="cppt-consciousness" class="{{ $examLabel }}">Kesadaran</label>
                                        <flux:select id="cppt-consciousness" wire:model="consciousness" class="w-full! min-w-0 sm:w-32!">
                                            <flux:select.option value="">Pilih</flux:select.option>
                                            @foreach ($fields['consciousness'] as $level)
                                                <flux:select.option :value="$level">{{ $level }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <x-cppt-dictation-button field="cppt-consciousness" label="Kesadaran" kind="choice" class="-ms-1" />
                                    </div>
                                    <div class="col-span-full flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                        <div class="flex items-center gap-1.5">
                                            <label for="cppt-vital-lingkar-perut" class="{{ $examLabel }}">LP (cm)</label>
                                            <flux:input id="cppt-vital-lingkar-perut" wire:model="vitals.lingkar_perut" :maxlength="$fields['vitals']['lingkar_perut'][1]" inputmode="decimal" class="w-16!" class:input="h-6!" />
                                            <x-cppt-dictation-button field="cppt-vital-lingkar-perut" label="LP (cm)" kind="number" class="-ms-1" />
                                        </div>
                                        <div class="flex min-w-0 items-center gap-1.5">
                                            <label for="cppt-allergy" class="{{ $examLabel }}">Alergi</label>
                                            <div class="relative w-36 min-w-0">
                                                <flux:input id="cppt-allergy" wire:model="allergy" maxlength="80" class:input="h-6! pe-8!" />
                                                <x-cppt-dictation-button field="cppt-allergy" label="Alergi" class="absolute end-1 top-0" />
                                            </div>
                                        </div>
                                    </div>
                                </fieldset>
                            </div>
                        </div>

                        @error('examination')
                            <p role="alert" class="text-xs text-rose-700 dark:text-rose-300">{{ $message }}</p>
                        @enderror
                        <x-cppt-dictation-dialog />
                    </form>
                    <div class="mt-3 overflow-hidden rounded-xl bg-white ring-1 ring-inset ring-workspace-line dark:bg-zinc-900 dark:ring-zinc-800 print:rounded-none print:ring-0">
                        <h3 class="flex items-center gap-2 px-3 py-2 text-section-title font-semibold text-workspace-heading dark:text-zinc-100">
                            <flux:icon.document-text aria-hidden="true" class="size-4 text-teal-700 dark:text-teal-300" /> Riwayat Pemeriksaan
                        </h3>
                        @php($examinations = $this->examinations)
                        <flux:table wire:key="cppt-examination-data" aria-label="Data pemeriksaan"
                            container:class="min-w-0 [&>ui-table-scroll-area]:pb-4 print:[&>ui-table-scroll-area]:pb-0"
                            class="compact-table striped-table table-auto! whitespace-nowrap [&_[data-flux-column]]:bg-teal-800! [&_[data-flux-column]]:py-1 [&_[data-flux-column]]:text-white! [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
                            <flux:table.columns>
                                <flux:table.column class="w-8 print:hidden"><span class="sr-only">Pilih</span></flux:table.column>
                                @foreach (['Tanggal', 'Jam', 'Pemeriksa', ...array_values($fields['notes']), ...array_column($fields['vitals'], 0), 'Kesadaran', 'Alergi'] as $heading)
                                    <flux:table.column>{{ $heading }}</flux:table.column>
                                @endforeach
                            </flux:table.columns>
                            <flux:table.rows>
                                @forelse ($examinations as $exam)
                                    @php($key = $exam->tgl_perawatan.'|'.$exam->jam_rawat)
                                    @php($canModify = $this->canSaveSection && $exam->nip === auth()->user()->khanza_staff_code)
                                    @php($editAction = "editExamination('{$exam->tgl_perawatan}', '{$exam->jam_rawat}')")
                                    <flux:table.row wire:key="cppt-exam-{{ $key }}" :wire:click="$canModify ? $editAction : null"
                                        :tabindex="$canModify ? '0' : null"
                                        x-on:keydown.enter.self.prevent="$el.click()" x-on:keydown.space.self.prevent="$el.click()"
                                        :class="$canModify ? 'cursor-pointer hover:bg-teal-50! focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-teal-600 dark:hover:bg-teal-950!' : null">
                                        <flux:table.cell class="print:hidden">
                                            <input type="checkbox" wire:model="selectedRecords" value="{{ $key }}" x-on:click.stop
                                                aria-label="Pilih pemeriksaan {{ $exam->tgl_perawatan }} {{ $exam->jam_rawat }}"
                                                @disabled(! $canModify)
                                                class="size-4 cursor-pointer align-middle accent-slate-800 disabled:cursor-default">
                                        </flux:table.cell>
                                        <flux:table.cell>{{ $exam->tgl_perawatan }}</flux:table.cell>
                                        <flux:table.cell>{{ $exam->jam_rawat }}</flux:table.cell>
                                        <flux:table.cell>{{ $exam->staff_name ?? $exam->nip }}</flux:table.cell>
                                        @foreach (array_keys($fields['notes']) as $field)
                                            <flux:table.cell>
                                                <div class="w-40 truncate">{{ filled($exam->{$field}) ? \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($exam->{$field}), 60) : '—' }}</div>
                                            </flux:table.cell>
                                        @endforeach
                                        @foreach ([...array_keys($fields['vitals']), 'kesadaran', 'alergi'] as $field)
                                            <flux:table.cell><div class="max-w-40 truncate">{{ filled($exam->{$field}) ? $exam->{$field} : '—' }}</div></flux:table.cell>
                                        @endforeach
                                    </flux:table.row>
                                @empty
                                    <flux:table.row>
                                        <flux:table.cell :colspan="6 + count($fields['notes']) + count($fields['vitals'])">
                                            Belum ada catatan pemeriksaan untuk kunjungan ini.
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforelse
                            </flux:table.rows>
                        </flux:table>
                        <flux:pagination :paginator="$examinations" class="shrink-0 print:hidden" />
                    </div>
                @endif
            </div>
            @unless ($isBridgePage)
            <footer aria-label="Tindakan CPPT" class="compact-form shrink-0 border-t border-workspace-line bg-white px-3 py-2 dark:border-zinc-800 dark:bg-zinc-900 print:hidden [&_button:enabled]:cursor-pointer">
                @if ($pendingDeletion === [])
                    <flux:error name="deletion" class="mb-2" />
                @endif
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    @if (in_array($section, ['diagnosa', 'resep'], true))
                        <div wire:key="cppt-catalog-search" x-show="$wire.tab === 'input'" x-cloak class="flex items-center gap-1.5">
                            <flux:input type="search" maxlength="100"
                                id="cppt-catalog-search-input"
                                :aria-label="$section === 'diagnosa' ? 'Cari diagnosa' : 'Cari obat'"
                                :placeholder="$section === 'diagnosa' ? 'Cari kode atau nama diagnosa' : 'Cari kode atau nama obat'"
                                class="w-48 min-w-0 max-w-full sm:w-72 [&_input]:h-6!"
                                x-on:input="$dispatch('cppt-search-catalog', $event.target.value)"
                                x-on:cppt-catalog-saved.window="$el.value = ''"
                                x-on:cppt-catalog-reset.window="$el.value = ''" />
                            @if ($section === 'resep')
                                <x-cppt-dictation-button field="cppt-catalog-search-input" label="Pencarian obat" kind="search" />
                            @endif
                            <flux:button type="button" size="xs" icon="check"
                                :aria-label="$section === 'diagnosa' ? 'Pindahkan diagnosa terpilih ke atas' : 'Pindahkan obat terpilih ke atas'"
                                :title="$section === 'diagnosa' ? 'Pindahkan diagnosa terpilih ke atas' : 'Pindahkan obat terpilih ke atas'"
                                class="text-teal-700 dark:text-teal-400 enabled:cursor-pointer"
                                x-on:click="$dispatch('cppt-promote-catalog')" />
                        </div>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <flux:button
                            type="submit"
                            :form="match ($section) {
                                'pemeriksaan' => $editingExamination === null ? 'cppt-examination-form' : null,
                                'diagnosa', 'resep' => 'cppt-catalog-form',
                                default => null,
                            }"
                            icon="check"
                            size="xs"
                            variant="primary"
                            :disabled="($section !== 'pemeriksaan' && $tab !== 'input') || $editingExamination !== null || (! $this->canSaveSection && ! ($section === 'pemeriksaan' && auth()->user()->khanza_admin && $selectedExaminerCode !== null))"
                            wire:loading.attr="disabled"
                            wire:target="saveExamination,saveCatalog"
                            class="text-compact-table!"
                        >Simpan</flux:button>
                        <flux:button :type="$editingExamination !== null ? 'submit' : 'button'"
                            :form="$editingExamination !== null ? 'cppt-examination-form' : null"
                            size="xs" icon="pencil-square"
                            :disabled="$editingExamination === null || ! $this->canSaveSection"
                            wire:loading.attr="disabled" wire:target="updateExamination"
                            class="border-amber-300! text-compact-table! text-amber-700! dark:text-amber-300!">Edit</flux:button>
                        <flux:button type="button" size="xs" icon="trash" wire:click="confirmDeletion"
                            :disabled="($section !== 'pemeriksaan' && $tab !== 'data') || ! $this->canSaveSection"
                            x-bind:disabled="(@js($section !== 'pemeriksaan') && $wire.tab !== 'data') || ! @js($this->canSaveSection) || !$wire.selectedRecords.length"
                            class="border-rose-300! text-compact-table! text-rose-700! dark:text-rose-300!">Hapus</flux:button>
                        <flux:button type="button" size="xs" icon="printer" x-on:click="window.print()"
                            :disabled="$section !== 'pemeriksaan' && $tab !== 'data'"
                            class="text-compact-table!">Cetak</flux:button>
                    </div>
                </div>
            </footer>
            @endunless
            @if ($section === 'resep')
                <x-cppt-dictation-dialog heading="Dikte resep" />
            @endif
        </section>
    </div>

    @if ($section === 'pemeriksaan' && auth()->user()->khanza_admin)
        <flux:modal name="cppt-examiner-picker" wire:close="closeExaminerPicker" aria-labelledby="cppt-examiner-picker-heading" class="w-full max-w-lg!">
            @if ($examinerPickerOpen)
                <div class="compact-form space-y-3">
                    <flux:heading id="cppt-examiner-picker-heading">Pilih Dokter Pemeriksa</flux:heading>
                    <flux:input type="search" aria-label="Cari dokter" placeholder="Cari kode atau nama dokter"
                        maxlength="100" wire:model.live.debounce.300ms="examinerSearch" autofocus />
                    <div class="max-h-[48dvh] overflow-auto rounded-md border border-workspace-line dark:border-zinc-700">
                        @forelse ($this->examinerOptions as $doctor)
                            <button type="button" wire:key="examiner-option-{{ $doctor->kd_dokter }}" wire:click="selectExaminer(@js($doctor->kd_dokter))"
                                class="grid w-full cursor-pointer grid-cols-[6rem_minmax(0,1fr)] gap-2 border-b border-workspace-line px-3 py-2 text-left text-compact-table last:border-b-0 hover:bg-teal-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-teal-600 dark:border-zinc-700 dark:hover:bg-teal-950">
                                <span>{{ $doctor->kd_dokter }}</span>
                                <span class="font-semibold">{{ $doctor->nm_dokter }}</span>
                            </button>
                        @empty
                            <p role="status" class="p-3 text-compact-table">Dokter aktif tidak ditemukan.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </flux:modal>
    @endif

    @include('components.rawat-jalan.cppt-patient-history')

    @if ($section === 'pemeriksaan' && $uncalledPatientNoticeOpen)
        <flux:modal wire:model.self="uncalledPatientNoticeOpen" aria-labelledby="cppt-uncalled-patient-heading" class="w-full max-w-sm">
            <flux:heading id="cppt-uncalled-patient-heading">Pasien belum dipanggil</flux:heading>
            <flux:text class="mt-2">Panggilan antrean untuk kunjungan ini belum tercatat.</flux:text>
            <div class="mt-4 flex justify-end">
                <flux:modal.close>
                    <flux:button type="button" size="sm" variant="primary">Mengerti</flux:button>
                </flux:modal.close>
            </div>
        </flux:modal>
    @endif

    <flux:modal name="cppt-delete-records" :closable="false" wire:close="cancelDeletion"
        aria-labelledby="cppt-delete-heading" class="w-full max-w-md!">
        <x-action-confirmation heading-id="cppt-delete-heading" heading="Konfirmasi penghapusan"
            confirm-label="Ya, hapus" confirm-action="deleteSelected" :danger="true"
            :error="$errors->first('deletion')">
            Apakah Anda yakin ingin menghapus {{ count($pendingDeletion) }} catatan CPPT yang dipilih?
        </x-action-confirmation>
    </flux:modal>
</x-jakarta-clock>
