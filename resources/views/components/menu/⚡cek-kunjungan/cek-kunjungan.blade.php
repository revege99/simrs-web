
<section aria-labelledby="pcare-visit-lookup-heading" class="visit-list-panel">
    <header class="flex shrink-0 items-center gap-2.5 border-b border-workspace-line bg-white px-4 py-2.5 dark:border-zinc-700 dark:bg-zinc-900">
        <span class="grid size-8 place-items-center rounded-lg bg-teal-50 text-teal-800 dark:bg-teal-950 dark:text-teal-200">
            <flux:icon.magnifying-glass class="size-4" aria-hidden="true" />
        </span>
        <h1 id="pcare-visit-lookup-heading" class="text-sm font-semibold text-workspace-heading dark:text-zinc-100">Cek Kunjungan</h1>
    </header>

    <div class="visit-list-toolbar">
        <form wire:submit="searchVisits" aria-label="Cari riwayat PCare" class="compact-form flex flex-wrap items-center gap-2" novalidate>
            <div class="flex max-w-full items-center gap-1.5">
                <label for="pcare-visit-rm" class="shrink-0 text-compact-table font-[550]">No. Rekam Medis</label>
                <flux:input id="pcare-visit-rm" wire:model.live.debounce.300ms="medicalRecordNumber" maxlength="15" class="w-32! min-w-0" />
            </div>
            <div class="flex max-w-full items-center gap-1.5">
                <flux:input id="pcare-visit-patient-name" aria-label="Nama Pasien" placeholder="Nama Pasien" wire:model="patientName" class="w-52! min-w-0" readonly />
                <flux:button type="button" size="sm" icon="paper-clip" wire:click="openPatientPicker"
                    aria-label="Cari pasien" title="Cari pasien" class="size-[30px]! enabled:cursor-pointer" />
                <flux:button type="submit" size="xs" icon="check" aria-label="Cari kunjungan" title="Cari kunjungan"
                    class="size-[30px]! enabled:cursor-pointer" />
            </div>
            <flux:error name="medicalRecordNumber" class="text-compact-table!" />
        </form>
    </div>

    @if ($searchedPatient === null)
        <flux:text class="p-4 text-compact-table">Masukkan No. Rekam Medis atau pilih pasien, lalu cari kunjungannya.</flux:text>
    @elseif ($this->history === null)
        <flux:text role="status" class="p-4 text-compact-table">Riwayat PCare sementara tidak dapat dimuat.</flux:text>
    @else
        @php($history = $this->history)
        <div class="min-h-0 flex-1 overflow-auto" aria-label="Riwayat kunjungan PCare">
            @include('components.rawat-jalan.pcare-visit-history-table', ['withActions' => false])
        </div>
        <flux:pagination :paginator="$history" class="shrink-0 border-t border-workspace-line px-3 py-2 dark:border-zinc-700" />
    @endif

    <flux:modal name="pcare-visit-patient-picker" wire:close="closePatientPicker" aria-labelledby="pcare-visit-patient-picker-heading" class="w-full max-w-6xl!">
        @if ($patientPickerOpen)
            <div class="space-y-3">
                <flux:heading id="pcare-visit-patient-picker-heading" size="lg">Pilih Pasien</flux:heading>
                <div class="compact-form">
                    <flux:input type="search" icon="magnifying-glass" aria-label="Cari pasien" placeholder="Nama pasien atau No. RM"
                        wire:model.live.debounce.300ms="patientSearch" maxlength="75" autofocus />
                </div>
                <flux:error name="medicalRecordNumber" />
                @php($patients = $this->patients)
                @if ($patients === null)
                    <flux:text role="status">Daftar pasien sementara tidak dapat dimuat.</flux:text>
                @else
                    <flux:table aria-label="Daftar pasien" class="compact-table striped-table table-auto! whitespace-nowrap [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
                        <flux:table.columns>
                            <flux:table.column>No. Rekam Medis</flux:table.column>
                            <flux:table.column>Nama Pasien</flux:table.column>
                            <flux:table.column>No. Kartu</flux:table.column>
                            <flux:table.column>NIK</flux:table.column>
                            <flux:table.column>Alamat</flux:table.column>
                            <flux:table.column>Tempat Lahir</flux:table.column>
                            <flux:table.column>Tgl. Lahir</flux:table.column>
                            <flux:table.column>Nama Ibu</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($patients as $patient)
                                <flux:table.row wire:key="pcare-lookup-patient-{{ $patient->no_rkm_medis }}"
                                    wire:click="selectPatient(@js($patient->no_rkm_medis))" class="cursor-pointer hover:bg-teal-50 dark:hover:bg-teal-950/40">
                                    <flux:table.cell>{{ $patient->no_rkm_medis }}</flux:table.cell>
                                    <flux:table.cell>
                                        <button type="button" wire:click.stop="selectPatient(@js($patient->no_rkm_medis))"
                                            class="cursor-pointer text-start font-semibold hover:underline">{{ $patient->nm_pasien }}</button>
                                    </flux:table.cell>
                                    <flux:table.cell>{{ trim((string) $patient->no_peserta) ?: '—' }}</flux:table.cell>
                                    <flux:table.cell>{{ $patient->no_ktp ?: '—' }}</flux:table.cell>
                                    <flux:table.cell><div class="min-w-32 max-w-52 whitespace-normal wrap-break-word">{{ $patient->alamat ?: '—' }}</div></flux:table.cell>
                                    <flux:table.cell>{{ $patient->tmp_lahir ?: '—' }}</flux:table.cell>
                                    <flux:table.cell>{{ $patient->tgl_lahir ?: '—' }}</flux:table.cell>
                                    <flux:table.cell>{{ $patient->nm_ibu ?: '—' }}</flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row><flux:table.cell colspan="8">Pasien tidak ditemukan.</flux:table.cell></flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                    <flux:pagination :paginator="$patients" />
                @endif
            </div>
        @endif
    </flux:modal>
</section>
