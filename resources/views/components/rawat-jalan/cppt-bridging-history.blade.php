@php($history = $this->bridgingHistory)
@php($overview = $this->bridgingOverview)

<div class="mb-3 rounded-lg border border-workspace-line bg-workspace-stripe/55 p-3 dark:border-zinc-700 dark:bg-zinc-800">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-section-title font-semibold text-workspace-heading dark:text-zinc-100">Riwayat Bridging PCare</h2>
        <flux:button type="button" size="sm" icon="document-text" variant="primary" wire:click="openBridgingForm"
            :loading="false" wire:loading.attr="disabled" wire:target="openBridgingForm"
            class="h-8! bg-teal-700! px-3! text-xs! font-semibold! text-white! hover:bg-teal-800! enabled:cursor-pointer">
            <span wire:loading.remove wire:target="openBridgingForm">Data Bridging</span>
            <span wire:loading wire:target="openBridgingForm">Memeriksa peserta…</span>
        </flux:button>
    </div>
    @include('components.rawat-jalan.cppt-bridging-timeline', ['timelineLabel' => 'Tahapan bridging kunjungan ini', 'stages' => $this->bridgingProgress])
    <form wire:submit="filterBridgingHistory" class="compact-form mt-2 flex flex-wrap items-center gap-x-3 gap-y-2 text-compact-table">
        <div role="group" aria-label="Rentang tanggal riwayat" class="flex flex-wrap items-center gap-1.5">
            <span class="font-medium">Tanggal</span>
            <flux:input id="cppt-bridging-start" aria-label="Tanggal awal" type="date" wire:model="bridgingStartDate" class="w-32!" />
            <span aria-hidden="true">–</span>
            <flux:input id="cppt-bridging-end" aria-label="Tanggal akhir" type="date" wire:model="bridgingEndDate" class="w-32!" />
        </div>
        <flux:button type="submit" size="xs" icon="magnifying-glass" class="h-[30px]! text-compact-table! enabled:cursor-pointer">Cari</flux:button>
    </form>
    <flux:error name="bridgingStartDate" />
    <flux:error name="bridgingEndDate" />
</div>

<div class="grid items-start gap-3 lg:grid-cols-2">
    <section aria-label="Riwayat kunjungan dan rujukan" class="visit-list-panel">
        @if ($history === null)
            <p role="status" class="p-3 text-compact-table">Riwayat PCare sementara tidak dapat dimuat.</p>
        @else
            <flux:table class="compact-table striped-table table-auto! whitespace-nowrap [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
                <flux:table.columns>
                    @foreach (['Tanggal', 'Jenis', 'No. Kunjungan', 'Poli'] as $label)
                        <flux:table.column>{{ $label }}</flux:table.column>
                    @endforeach
                    @if ($this->canSavePcareBridging)
                        <flux:table.column align="end">Aksi</flux:table.column>
                    @endif
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($history as $record)
                        @php($active = $selectedBridgingRecord === ['type' => $record->record_type, 'visit' => $record->no_rawat])
                        <flux:table.row wire:key="pcare-{{ $record->record_type }}-{{ $record->no_rawat }}"
                            wire:click="selectBridgingRecord(@js($record->record_type), @js($record->no_rawat))"
                            :class="$active ? 'bg-teal-50! dark:bg-teal-950!' : 'cursor-pointer hover:bg-teal-50! dark:hover:bg-teal-950!'">
                            <flux:table.cell>{{ $record->tglDaftar }}</flux:table.cell>
                            <flux:table.cell>
                                <button type="button" wire:click.stop="selectBridgingRecord(@js($record->record_type), @js($record->no_rawat))"
                                    aria-pressed="{{ $active ? 'true' : 'false' }}"
                                    class="cursor-pointer rounded font-semibold focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-teal-600">{{ $record->type_label }}</button>
                            </flux:table.cell>
                            <flux:table.cell>{{ $record->noKunjungan ?: '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $record->nmPoli ?: '—' }}</flux:table.cell>
                            @if ($this->canSavePcareBridging)
                                <flux:table.cell align="end">
                                    <flux:button type="button" size="xs" icon="pencil-square" variant="ghost"
                                        :aria-label="'Edit kunjungan '.$record->noKunjungan" :disabled="blank($record->noKunjungan)"
                                        wire:click.stop="openBridgingEdit(@js($record->record_type), @js($record->no_rawat))"
                                        class="size-6! text-amber-700! enabled:cursor-pointer dark:text-amber-300!" />
                                </flux:table.cell>
                            @endif
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell :colspan="$this->canSavePcareBridging ? 5 : 4">Belum ada riwayat PCare untuk pasien ini.</flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
            <flux:pagination :paginator="$history" class="px-3 pb-2" />
        @endif
    </section>

    <section aria-label="Rincian riwayat PCare" class="visit-list-panel p-3">
        @if ($overview === null)
            <p role="status" class="text-compact-table text-workspace-secondary dark:text-zinc-300">
                {{ $selectedBridgingRecord === null ? 'Pilih satu baris untuk melihat rinciannya.' : 'Rincian riwayat tidak tersedia.' }}
            </p>
        @else
            <h3 class="mb-2 text-section-title font-semibold text-workspace-heading dark:text-zinc-100">{{ $overview->type_label }}</h3>
            <dl class="grid grid-cols-[minmax(6rem,auto)_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-compact-table">
                @foreach ([
                    'Tanggal' => $overview->tglDaftar ?? null,
                    'No. Rawat' => $overview->no_rawat,
                    'No. Kunjungan' => $overview->noKunjungan ?? null,
                    'Poli' => $overview->nmPoli ?? null,
                    'Dokter' => $overview->nmDokter ?? null,
                    'Keluhan' => $overview->keluhan ?? null,
                    'Anamnesa' => $overview->anamnesa ?? null,
                    'Diagnosis 1' => $overview->nmDiag1 ?? $overview->kdDiag1 ?? null,
                    'Diagnosis 2' => $overview->nmDiag2 ?? $overview->kdDiag2 ?? null,
                    'Diagnosis 3' => $overview->nmDiag3 ?? $overview->kdDiag3 ?? null,
                    'Terapi' => $overview->terapiObat ?? $overview->terapi ?? null,
                    'Terapi non-obat' => $overview->terapiNonObat ?? $overview->terapi_non_obat ?? null,
                    'Status Pulang' => $overview->nmStatusPulang ?? null,
                    'Tanggal Rujukan' => $overview->tglEstRujuk ?? null,
                    'Faskes Rujukan' => $overview->nmPPK ?? $overview->NmPPKRujukanKhusus ?? $overview->kdPPK ?? null,
                    'Subspesialis' => $overview->nmSubSpesialis ?? null,
                    'Rujukan Khusus' => $overview->nmKhusus ?? null,
                    'Sarana' => $overview->nmSarana ?? null,
                    'TACC' => $overview->nmTACC ?? null,
                    'Alasan TACC' => $overview->alasanTACC ?? null,
                    'Catatan Rujukan' => $overview->catatan ?? null,
                    'Status Pengiriman' => $overview->status ?? null,
                ] as $label => $value)
                    @if (filled($value))
                        <dt class="font-semibold text-workspace-secondary dark:text-zinc-300">{{ $label }}</dt>
                        <dd class="min-w-0 wrap-anywhere">{{ $value }}</dd>
                    @endif
                @endforeach
            </dl>
        @endif
    </section>
</div>

<flux:modal name="cppt-bridging-data" :closable="false" :dismissible="false" :escapable="false"
    wire:close="closeBridgingForm" aria-labelledby="cppt-bridging-modal-heading" class="w-full max-w-5xl! overflow-hidden! p-0!">
    @if ($bridgingFormOpen)
        <div wire:key="cppt-bridging-form-{{ $editingBridgingVisit['number'] ?? 'new' }}" class="flex max-h-[90dvh] flex-col">
            <header class="flex shrink-0 items-center justify-between gap-2 border-b border-workspace-line bg-white px-4 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading id="cppt-bridging-modal-heading">{{ $editingBridgingVisit === null ? 'Data Bridging' : 'Edit Kunjungan PCare' }}</flux:heading>
                <flux:modal.close>
                    <flux:button type="button" size="sm" icon="x-mark" variant="ghost" aria-label="Tutup Data Bridging" class="cursor-pointer" />
                </flux:modal.close>
            </header>
            <div class="min-h-0 flex-1 overflow-auto px-4 py-3">
                @if ($bridgingParticipantNotice !== null)
                    <p role="status" class="mb-3 rounded-md bg-amber-50 px-3 py-2 text-compact-table text-amber-900 dark:bg-amber-950 dark:text-amber-200">{{ $bridgingParticipantNotice }}</p>
                @endif
                <x-cppt-bridging-form :visit="$visit" :visit-number="$editingBridgingVisit['visit'] ?? $visitNumber" :exam-date="$examDate" :prefill="$this->bridgingPrefill"
                    :participant="$bridgingParticipant" :subspecialist="$referralSubspecialist" :provider="$referralProvider"
                    :special-referral-options="$this->specialReferralOptions" :blood-disorder-options="$this->bloodDisorderOptions" :edit="$editingBridgingVisit" />
            </div>
            <footer class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-workspace-line px-4 py-2 dark:border-zinc-700">
                @if ($editingBridgingVisit === null)
                    <flux:button type="submit" form="cppt-bridging-save" size="xs" icon="check" variant="primary"
                        wire:loading.attr="disabled" wire:target="savePcareBridging" :disabled="!$this->canSavePcareBridging"
                        class="enabled:cursor-pointer">Simpan</flux:button>
                @else
                    <flux:button type="submit" form="cppt-bridging-save" size="xs" icon="pencil-square"
                        wire:loading.attr="disabled" wire:target="preparePcareBridgingEdit,confirmPcareBridgingEdit"
                        :disabled="!$this->canSavePcareBridging"
                        class="border-amber-300! text-compact-table! text-amber-700! enabled:cursor-pointer dark:text-amber-300!">Edit</flux:button>
                @endif
            </footer>
        </div>
    @endif
</flux:modal>

<flux:modal name="cppt-bridging-edit-confirmation" :closable="false" wire:close="cancelPcareBridgingEdit"
    aria-labelledby="cppt-bridging-edit-confirmation-title" class="w-full max-w-[25rem]! p-4 sm:p-5">
    @if ($pendingBridgingEdit !== null && $editingBridgingVisit !== null)
        <x-action-confirmation heading-id="cppt-bridging-edit-confirmation-title" heading="Konfirmasi perubahan"
            confirm-label="Ya, ganti" confirm-action="confirmPcareBridgingEdit" cancel-action="cancelPcareBridgingEdit">
            @if ($editingBridgingVisit['referral'] !== null && ($pendingBridgingEdit['input']['kode-status-pulang'] ?? null) === '3')
                Batalkan rujukan untuk kunjungan PCare <strong>{{ $editingBridgingVisit['number'] }}</strong> dan simpan sebagai kunjungan umum?
            @elseif ($editingBridgingVisit['referral'] === null && $pendingBridgingEdit['referral'] !== null)
                Ubah kunjungan PCare <strong>{{ $editingBridgingVisit['number'] }}</strong> menjadi rujukan?
            @else
                Apakah Anda yakin ingin mengubah kunjungan PCare <strong>{{ $editingBridgingVisit['number'] }}</strong>?
            @endif
        </x-action-confirmation>
    @endif
</flux:modal>

@if ($bridgingFormOpen)
    <flux:modal name="cppt-referral-picker" aria-labelledby="cppt-referral-heading" class="w-full max-w-lg">
        <div class="compact-form space-y-3" x-data="{ specialistSearch: '', search: '', loadingSpecialists: false }">
            <flux:heading id="cppt-referral-heading">Pilih Subspesialis PCare</flux:heading>
            <label for="cppt-referral-specialist">Spesialis</label>
            <flux:input id="cppt-referral-specialist" type="search" x-model="specialistSearch" autofocus
                x-on:input.debounce.2000ms="
                    if (!$el.closest('dialog')?.open || !specialistSearch.trim() || loadingSpecialists || $wire.referralSpecialists.length) return;
                    loadingSpecialists = true;
                    try { await $wire.loadReferralSpecialists(); } finally { loadingSpecialists = false; }
                "
                placeholder="Cari kode atau nama spesialis" />
            @if ($referralSpecialists === [])
                <p x-show="!specialistSearch.trim()" class="text-compact-table">Ketik kode atau nama untuk mencari spesialis.</p>
            @endif
            @if ($referralSpecialists !== [])
                @php($specialistTerms = array_map(fn (array $row) => mb_strtolower($row['code'].' '.$row['name']), $referralSpecialists))
                <ul aria-label="Hasil pencarian spesialis"
                    class="max-h-36 overflow-auto divide-y divide-workspace-line rounded-md border border-workspace-line dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach ($referralSpecialists as $index => $row)
                        <li wire:key="referral-specialist-{{ $index }}"
                            x-show="@js($specialistTerms[$index]).includes(specialistSearch.trim().toLowerCase())">
                            <button type="button" wire:click="chooseReferralSpecialist({{ $index }})" x-on:click="search = ''"
                                wire:loading.attr="disabled" wire:target="chooseReferralSpecialist,loadReferralSpecialists"
                                aria-pressed="{{ $row === $referralSpecialist ? 'true' : 'false' }}"
                                class="flex w-full items-center gap-3 px-3 py-1.5 text-left text-compact-table enabled:cursor-pointer hover:bg-teal-50 focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-teal-700 aria-pressed:bg-teal-100 dark:hover:bg-teal-950 dark:aria-pressed:bg-teal-900">
                                <span class="min-w-12 font-semibold">{{ $row['code'] }}</span>
                                <span>{{ $row['name'] }}</span>
                            </button>
                        </li>
                    @endforeach
                    <li x-cloak x-show="!@js($specialistTerms).some(term => term.includes(specialistSearch.trim().toLowerCase()))"
                        class="px-3 py-2 text-compact-table">Spesialis tidak ditemukan.</li>
                </ul>
            @endif
            @if ($referralSpecialist !== null && $referralSubspecialists === null)
                @php($specialistIndex = array_search($referralSpecialist, $referralSpecialists, true))
                @if ($specialistIndex !== false)
                    <flux:button type="button" size="xs" icon="check" wire:click="chooseReferralSpecialist({{ $specialistIndex }})"
                        class="text-emerald-700! enabled:cursor-pointer">Ambil Subspesialis</flux:button>
                @endif
            @endif
            <flux:error name="referralReference" />
            <p wire:loading wire:target="chooseReferralSpecialist,loadReferralSpecialists" role="status" class="text-compact-table">Memuat referensi PCare…</p>
            @if ($referralSubspecialists !== null)
                <div wire:loading.remove wire:target="chooseReferralSpecialist,loadReferralSpecialists" class="space-y-2">
                    <flux:input type="search" x-model="search" aria-label="Cari subspesialis" placeholder="Cari kode atau nama subspesialis" />
                    <div class="max-h-[45dvh] overflow-auto">
                        <flux:table class="compact-table striped-table table-auto!">
                            <flux:table.columns>
                                <flux:table.column>Kode</flux:table.column>
                                <flux:table.column>Subspesialis</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @forelse ($referralSubspecialists as $index => $row)
                                    <flux:table.row wire:key="referral-subspecialist-{{ $referralSpecialist['code'] }}-{{ $index }}"
                                        x-show="@js(mb_strtolower($row['code'].' '.$row['name'])).includes(search.trim().toLowerCase())">
                                        <flux:table.cell colspan="2" class="p-0!">
                                            <button type="button" wire:click="chooseReferralSubspecialist({{ $index }})"
                                                class="flex w-full cursor-pointer items-center gap-3 px-3 py-1.5 text-left text-compact-table hover:bg-teal-50 focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-teal-700 dark:hover:bg-teal-950">
                                                <span class="w-16 shrink-0 font-semibold">{{ $row['code'] }}</span>
                                                <span>{{ $row['name'] }}</span>
                                            </button>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @empty
                                    <flux:table.row><flux:table.cell colspan="2">Belum ada subspesialis untuk spesialis ini.</flux:table.cell></flux:table.row>
                                @endforelse
                            </flux:table.rows>
                        </flux:table>
                    </div>
                </div>
            @endif
        </div>
    </flux:modal>
@endif

@if ($bridgingFormOpen)
    @include('components.rawat-jalan.cppt-referral-lookups')
    <flux:modal name="cppt-diagnosis-picker" wire:close="closeDiagnosisPicker" aria-labelledby="cppt-diagnosis-picker-heading" class="w-full max-w-lg">
        @if ($diagnosisPicker !== null)
            <div class="compact-form space-y-3">
                <flux:heading id="cppt-diagnosis-picker-heading">Pilih {{ $diagnosisPicker }} PCare</flux:heading>
                <flux:input type="search" aria-label="Cari diagnosa PCare" placeholder="Cari kode atau nama diagnosa"
                    maxlength="100" wire:model.live.debounce.1500ms="diagnosisSearch" autofocus />
                <p wire:loading wire:target="diagnosisSearch" role="status" class="text-compact-table">Memuat referensi PCare…</p>
                @if ($diagnosisReferences === [])
                    <p role="status" wire:loading.remove wire:target="diagnosisSearch" class="text-compact-table">Diagnosa tidak ditemukan.</p>
                @elseif ($diagnosisReferences !== null)
                    <div aria-hidden="true" class="grid grid-cols-[5rem_minmax(0,1fr)_6rem] gap-3 px-3 text-compact-table font-semibold">
                        <span>Kode</span><span>Nama Diagnosa</span><span>Nonspesialis</span>
                    </div>
                    <ul aria-label="Hasil pencarian diagnosa" wire:loading.remove wire:target="diagnosisSearch"
                        class="max-h-[45dvh] divide-y divide-workspace-line overflow-auto rounded-md border border-workspace-line dark:divide-zinc-700 dark:border-zinc-700">
                        @foreach ($diagnosisReferences as $index => $diagnosis)
                            <li wire:key="pcare-diagnosis-{{ $index }}-{{ $diagnosis['code'] }}">
                                <button type="button" wire:click="chooseDiagnosisReference({{ $index }})"
                                    wire:loading.attr="disabled" wire:target="chooseDiagnosisReference"
                                    class="grid w-full grid-cols-[5rem_minmax(0,1fr)_6rem] items-center gap-3 px-3 py-1.5 text-left text-compact-table enabled:cursor-pointer hover:bg-teal-50 focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-teal-700 dark:hover:bg-teal-950">
                                    <span class="font-semibold">{{ $diagnosis['code'] }}</span>
                                    <span>{{ $diagnosis['name'] }}</span>
                                    <span>{{ match ($diagnosis['nonSpesialis'] ?? null) { true => 'true', false => 'false', default => '—' } }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <flux:error name="diagnosisSearch" />
            </div>
        @endif
    </flux:modal>
@endif
