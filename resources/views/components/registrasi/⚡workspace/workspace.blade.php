<x-jakarta-clock time="registrationTime" running="registrationClockRunning"
    x-on:registration-focus="requestAnimationFrame(() => document.getElementById($event.detail.target)?.focus())"
    class="flex min-h-0 min-w-0 flex-1 flex-col"
>
    @php($canManageVisits = auth()->user()->can('manage-khanza-registration'))
    @php($canCreateDeletePatients = auth()->user()->can('create-delete-khanza-patients'))
    @php($canEditPatients = auth()->user()->can('edit-khanza-patients'))
    @php($canMergePatients = $patientSearchOpen && auth()->user()->can('merge-khanza-patients'))
    @php($canManagePatientRow = $canEditPatients || $canMergePatients)
    @php($canOpenVisit = $canManageVisits || auth()->user()->khanza_doctor_code !== null)
    <div class="mx-[13px] flex min-h-0 flex-1 flex-col gap-2 sm:mx-[21px]">
        @include('components.registrasi.registration-form')
        <section aria-label="Pasien terdaftar" class="visit-list-panel">
            <div class="visit-list-toolbar">
                <x-visit-filters :options="$this->visitFilterOptions" label="Filter pasien terdaftar" :mobile-layout="true" />
            </div>

            @php($visits = $this->visits)
            @if ($visits === null)
                <flux:text role="status" class="px-[15px] pb-2.5">Daftar kunjungan Khanza sementara tidak dapat dimuat.</flux:text>
            @else
                <flux:table aria-label="Daftar pasien terdaftar" class="compact-table striped-table table-auto! [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5" container:class="visit-table-container">
                    <flux:table.columns sticky>
                        @if ($canManageVisits)
                            <flux:table.column><span class="sr-only">Pilih registrasi</span></flux:table.column>
                        @endif
                        <flux:table.column>No. Registrasi</flux:table.column>
                        <flux:table.column>No. Rawat</flux:table.column>
                        <flux:table.column>Tgl. Reg</flux:table.column>
                        <flux:table.column>Jam. Reg</flux:table.column>
                        <flux:table.column>No. Rekam Medis</flux:table.column>
                        <flux:table.column>Nama Pasien</flux:table.column>
                        <flux:table.column>Dokter</flux:table.column>
                        <flux:table.column>Unit/Poli</flux:table.column>
                        <flux:table.column>J. Bayar</flux:table.column>
                        <flux:table.column>Status</flux:table.column>
                        @if ($canManageVisits)
                            <flux:table.column align="end" sticky>Aksi</flux:table.column>
                        @endif
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($visits as $visit)
                            <flux:table.row wire:key="visit-{{ $visit->no_rawat }}"
                                x-on:click="@js($canOpenVisit) && !$event.target.closest('[data-registration-row-actions]') && $wire.openVisitEdit(@js($visit->no_rawat))"
                                :class="$canOpenVisit ? 'cursor-pointer hover:bg-teal-50 focus-within:bg-teal-50 dark:hover:bg-teal-950 dark:focus-within:bg-teal-950' : null">
                                @if ($canManageVisits)
                                    <flux:table.cell data-registration-row-actions>
                                        <input type="checkbox" wire:model="selectedVisits" value="{{ $visit->no_rawat }}" x-on:click.stop
                                            aria-label="Pilih registrasi {{ $visit->no_rawat }}" class="size-4 cursor-pointer accent-teal-700" />
                                    </flux:table.cell>
                                @endif
                                <flux:table.cell>{{ $visit->no_reg ?? '—' }}</flux:table.cell>
                                <flux:table.cell>{{ $visit->no_rawat }}</flux:table.cell>
                                <flux:table.cell>{{ $visit->tgl_registrasi }}</flux:table.cell>
                                <flux:table.cell>{{ $visit->jam_reg ?? '—' }}</flux:table.cell>
                                <flux:table.cell>{{ $visit->no_rkm_medis ?? '—' }}</flux:table.cell>
                                <flux:table.cell>
                                    @if ($canOpenVisit)
                                        <button type="button" aria-label="{{ $canManageVisits ? 'Edit' : 'Lihat' }} registrasi {{ $visit->no_rawat }}"
                                            class="cursor-pointer text-start font-[550] text-workspace-heading focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-slate-200">{{ $visit->nm_pasien ?? '—' }}</button>
                                    @else
                                        <span class="font-[550] text-workspace-heading dark:text-slate-200">{{ $visit->nm_pasien ?? '—' }}</span>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell>{{ $visit->nm_dokter ?? '—' }}</flux:table.cell>
                                <flux:table.cell>{{ $visit->nm_poli ?? '—' }}</flux:table.cell>
                                <flux:table.cell>{{ $visit->png_jawab ?? '—' }}</flux:table.cell>
                                <flux:table.cell>{{ $visit->stts ?? '—' }}</flux:table.cell>
                                @if ($canManageVisits)
                                    <flux:table.cell align="end" sticky data-registration-row-actions class="bg-white dark:bg-zinc-900">
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button type="button" size="xs" variant="ghost" icon="ellipsis-horizontal" aria-label="Aksi kunjungan {{ $visit->no_rawat }}" class="enabled:cursor-pointer" />
                                        <flux:menu>
                                            <flux:menu.item icon="pencil-square" class="cursor-pointer!" wire:click="openVisitEdit(@js($visit->no_rawat))">Edit</flux:menu.item>
                                            <flux:menu.item icon="trash" variant="danger" class="cursor-pointer!" wire:click="confirmVisitDeletion(@js($visit->no_rawat))">Hapus</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                    </flux:table.cell>
                                @endif
                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell :colspan="$canManageVisits ? 12 : 10" class="py-5">Tidak ada kunjungan yang sesuai dengan filter.</flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            @endif
        </section>

    </div>

    <footer aria-label="Tindakan registrasi"
        class="compact-form flex shrink-0 flex-wrap items-center gap-2 border-t border-workspace-line bg-white px-3 py-2 sm:px-5 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:button type="submit" form="registration-form" size="xs" variant="primary"
            :disabled="$editingVisitNumber !== null" wire:loading.attr="disabled" wire:target="saveRegistration,updateVisit"
            class="text-compact-table! enabled:cursor-pointer">Simpan</flux:button>
        @if ($canManageVisits)
            <flux:button id="registration-request-update" type="button" size="xs" icon="pencil-square" wire:click="confirmVisitUpdate"
                :disabled="$editingVisitNumber === null" wire:loading.attr="disabled" wire:target="saveRegistration,updateVisit"
                class="border-amber-300! text-compact-table! text-amber-700! enabled:cursor-pointer dark:text-amber-300!">Edit</flux:button>
            <flux:button type="button" size="xs" icon="trash" wire:click="confirmVisitDeletion"
                x-bind:disabled="!$wire.selectedVisits.length" wire:loading.attr="disabled" wire:target="confirmVisitDeletion,deleteVisit"
                class="border-rose-300! text-compact-table! text-rose-700! enabled:cursor-pointer dark:text-rose-300!">Hapus</flux:button>
        @endif
        @if ($editingVisitNumber !== null)
            <flux:button type="button" size="xs" wire:click="openRegistration"
                class="text-compact-table! enabled:cursor-pointer">{{ $canManageVisits ? 'Batal edit' : 'Tutup detail' }}</flux:button>
        @endif
        <flux:button :href="route('dashboard')" size="xs" class="cursor-pointer text-compact-table!">Keluar</flux:button>
    </footer>

    <flux:modal name="registration-patient-search" :closable="false" :dismissible="false" :escapable="true" wire:close="closePatientSearch"
        aria-labelledby="registration-patient-search-title"
        class="h-[40rem] max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[72rem]! overflow-hidden! p-4 sm:p-5">
        @if ($patientSearchOpen)
            <div class="relative flex h-full min-h-0 flex-col">
            <div class="mb-3 flex shrink-0 flex-wrap items-center justify-between gap-2">
                <h2 id="registration-patient-search-title" class="text-section-title font-semibold text-workspace-heading">
                    {{ $patientFormOpen ? ($editingPatientNumber === null ? 'Input RM Baru' : 'Edit Data Pasien') : 'Cari pasien' }}
                </h2>
                @if ($patientFormOpen)
                    <flux:button type="button" size="sm" icon="arrow-left" wire:click="cancelPatientForm"
                        class="h-[30px]! text-xs! enabled:cursor-pointer">Kembali ke daftar</flux:button>
                @else
                    <flux:button type="button" size="sm" icon="arrow-left" wire:click="closePatientSearch"
                        class="h-[30px]! text-xs! enabled:cursor-pointer">Kembali ke form</flux:button>
                @endif
            </div>
            @if ($patientFormOpen)
                @include('components.registrasi.patient-master-form')
            @elseif ($patientMergeSource !== [])
                <section aria-labelledby="registration-merge-patients-title"
                    class="absolute inset-x-0 top-1/2 z-30 mx-auto max-h-[85%] w-full max-w-lg -translate-y-1/2 space-y-3 overflow-y-auto overscroll-contain rounded-lg border border-workspace-line bg-white p-3 text-xs shadow-xl sm:p-4 dark:bg-zinc-900"
                    wire:key="registration-merge-patients">
                    <flux:heading id="registration-merge-patients-title">Gabung Data Pasien</flux:heading>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach (['RM sumber' => $patientMergeSource, 'RM tujuan' => $patientMergeTarget] as $label => $identity)
                            <div class="rounded-lg border border-workspace-line bg-workspace-stripe p-3">
                                <p class="font-semibold">{{ $label }}</p>
                                @if ($identity !== [])
                                    <p class="mt-1">{{ $identity['no_rkm_medis'] }} · {{ $identity['nm_pasien'] }}</p>
                                    <p>Tgl. lahir {{ $identity['tgl_lahir'] ?: '—' }} · NIK {{ $identity['no_ktp'] ?: '—' }}</p>
                                @else
                                    <p class="mt-1">Cari nomor RM tujuan untuk memeriksa identitas.</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if ($patientMergeTarget === [])
                        <form wire:submit="previewPatientMerge" class="flex flex-wrap items-end gap-2">
                            <flux:input wire:model="patientMergeNumber" label="No. RM tujuan" maxlength="15" class="w-52" />
                            <flux:button type="submit" icon="magnifying-glass" size="sm" class="enabled:cursor-pointer">Periksa RM</flux:button>
                        </form>
                    @else
                        <p>Pastikan kedua RM milik pasien yang sama. Riwayat akan dipindahkan ke RM tujuan dan RM sumber akan dihapus.</p>
                    @endif
                    <div class="flex justify-end gap-2">
                        <flux:button type="button" size="sm" wire:click="cancelPatientMerge" class="enabled:cursor-pointer">Batal</flux:button>
                        @if ($patientMergeTarget !== [])
                            <flux:button type="button" size="sm" variant="danger" icon="arrows-pointing-in" wire:click="mergePatients"
                                wire:loading.attr="disabled" wire:target="mergePatients" class="enabled:cursor-pointer">Ya, gabungkan RM</flux:button>
                        @endif
                    </div>
                </section>
            @elseif ($patientsPendingDelete !== [])
                <x-action-confirmation wire:key="registration-delete-patients"
                    heading-id="registration-delete-patients-title" heading="Konfirmasi hapus pasien"
                    confirm-label="Ya, hapus" confirm-action="deletePatients" cancel-action="cancelPatientDeletion" :danger="true">
                    Apakah Anda yakin ingin menghapus <strong>{{ count($patientsPendingDelete) }} data pasien</strong> yang dipilih?
                </x-action-confirmation>
            @endif
            @if (! $patientFormOpen && $patientsPendingDelete === [])
            <div wire:key="registration-search-step" @if ($patientMergeSource !== []) inert @endif class="flex min-h-0 flex-1 flex-col gap-3">
                <div class="compact-form flex shrink-0 flex-wrap items-center gap-2 rounded-lg border border-workspace-line bg-workspace-stripe px-3 py-2 dark:border-zinc-700 dark:bg-zinc-800">
                    <flux:input id="registration-patient-search" type="search" aria-label="Cari pasien" placeholder="No. RM, nama, No. Kartu, NIK, atau nama ibu"
                        wire:model.live.debounce.300ms="patientSearch" maxlength="75" class="w-full min-w-0 sm:w-1/2" />
                    @if ($canCreateDeletePatients)
                        <flux:button type="button" size="xs" icon="user-plus" variant="primary" wire:click="beginPatientForm"
                            class="enabled:cursor-pointer">Input RM Baru</flux:button>
                        <flux:button type="button" size="xs" icon="trash" wire:click="confirmPatientDeletion"
                            x-bind:disabled="!$wire.checkedPatients.length"
                            class="ms-auto border-rose-300! text-rose-700! enabled:cursor-pointer dark:text-rose-300!">Hapus</flux:button>
                    @endif
                </div>

                @php($patients = $this->patients)
                @if ($patients !== null)
                    <flux:table :paginate="$patients" class="compact-table striped-table table-auto! [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5" aria-labelledby="registration-patient-search-title"
                        container:class="min-h-0 flex-1 [&>ui-table-scroll-area]:min-h-0 [&>ui-table-scroll-area]:flex-1">
                        <flux:table.columns sticky>
                            @if ($canCreateDeletePatients)
                                <flux:table.column><span class="sr-only">Pilih untuk dihapus</span></flux:table.column>
                            @endif
                            <flux:table.column>No. Rekam Medis</flux:table.column>
                            <flux:table.column>Nama Pasien</flux:table.column>
                            <flux:table.column>No. Kartu</flux:table.column>
                            <flux:table.column>NIK</flux:table.column>
                            <flux:table.column>Alamat</flux:table.column>
                            <flux:table.column>Tempat Lahir</flux:table.column>
                            <flux:table.column>Tgl. Lahir</flux:table.column>
                            <flux:table.column>Nama Ibu</flux:table.column>
                            @if ($canManagePatientRow)
                                <flux:table.column align="end" sticky>Aksi</flux:table.column>
                            @endif
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($patients as $patient)
                                <flux:table.row wire:key="patient-{{ $patient->no_rkm_medis }}"
                                    wire:click="selectPatient(@js($patient->no_rkm_medis))"
                                    class="cursor-pointer hover:bg-teal-50 focus-within:bg-teal-50 dark:hover:bg-teal-950 dark:focus-within:bg-teal-950">
                                    @if ($canCreateDeletePatients)
                                        <flux:table.cell>
                                            <input type="checkbox" wire:model="checkedPatients" value="{{ $patient->no_rkm_medis }}" x-on:click.stop
                                                aria-label="Centang pasien {{ $patient->no_rkm_medis }}" class="size-4 cursor-pointer accent-teal-700" />
                                        </flux:table.cell>
                                    @endif
                                    <flux:table.cell>{{ $patient->no_rkm_medis }}</flux:table.cell>
                                    <flux:table.cell>
                                        <button type="button" aria-label="Pilih {{ $patient->nm_pasien }}, {{ $patient->no_rkm_medis }}"
                                            class="cursor-pointer rounded text-start font-[550] text-workspace-heading focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 dark:text-slate-200">
                                            {{ $patient->nm_pasien ?: '—' }}
                                        </button>
                                    </flux:table.cell>
                                    <flux:table.cell>{{ trim((string) $patient->no_peserta) ?: '—' }}</flux:table.cell>
                                    <flux:table.cell>{{ $patient->no_ktp ?: '—' }}</flux:table.cell>
                                    <flux:table.cell><div class="min-w-32 max-w-52 whitespace-normal break-words">{{ $patient->alamat ?: '—' }}</div></flux:table.cell>
                                    <flux:table.cell>{{ $patient->tmp_lahir ?: '—' }}</flux:table.cell>
                                    <flux:table.cell>{{ $patient->tgl_lahir ?: '—' }}</flux:table.cell>
                                    <flux:table.cell>{{ $patient->nm_ibu ?: '—' }}</flux:table.cell>
                                    @if ($canManagePatientRow)
                                        <flux:table.cell align="end" sticky x-on:click.stop class="bg-white dark:bg-zinc-900">
                                            <flux:dropdown position="bottom" align="end">
                                                <flux:button type="button" size="xs" icon="ellipsis-horizontal" variant="ghost"
                                                    :aria-label="'Aksi pasien '.$patient->no_rkm_medis" class="enabled:cursor-pointer" />
                                                <flux:menu>
                                                    @if ($canEditPatients)
                                                        <flux:menu.item icon="pencil-square" wire:click="beginPatientForm(@js($patient->no_rkm_medis))" class="cursor-pointer">Edit</flux:menu.item>
                                                    @endif
                                                    @if ($canMergePatients)
                                                        <flux:menu.item icon="arrows-pointing-in" wire:click="beginPatientMerge(@js($patient->no_rkm_medis))" class="cursor-pointer">Gabung data pasien</flux:menu.item>
                                                    @endif
                                                </flux:menu>
                                            </flux:dropdown>
                                        </flux:table.cell>
                                    @endif
                                </flux:table.row>
                            @empty
                                <flux:table.row>
                                    <flux:table.cell :colspan="8 + (int) $canCreateDeletePatients + (int) $canManagePatientRow" class="py-5">Pasien tidak ditemukan.</flux:table.cell>
                                </flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                @endif
            </div>
            @endif
            </div>
        @endif
    </flux:modal>

    <flux:modal name="registration-update" :closable="false" wire:close="cancelVisitUpdate"
        aria-labelledby="registration-update-title" class="w-full max-w-[25rem]! p-4 sm:p-5">
        @if ($confirmingVisitUpdate)
            <x-action-confirmation wire:key="registration-confirm-update"
                heading-id="registration-update-title" heading="Konfirmasi perubahan"
                confirm-label="Ya, ganti" confirm-action="updateVisit" cancel-action="cancelVisitUpdate"
                cancel-id="registration-cancel-update">
                Apakah Anda yakin ingin mengubah registrasi <strong>{{ $editingVisitNumber }}</strong>?
            </x-action-confirmation>
        @endif
    </flux:modal>

    <flux:modal name="registration-delete" :closable="false" wire:close="cancelVisitDeletion"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'registration-delete-title')"
        class="w-[calc(100%-2rem)] max-w-[25rem] p-4 sm:p-5">
        @if ($deletingVisitNumbers !== [])
        <x-action-confirmation
            heading-id="registration-delete-title"
            heading="Konfirmasi hapus"
            confirm-label="Ya, hapus"
            confirm-action="deleteVisit"
            :danger="true"
        >
            @if (count($deletingVisitNumbers) === 1)
                Apakah Anda yakin ingin menghapus registrasi <strong>{{ $deletingVisitNumbers[0] }}</strong>?
            @else
                Apakah Anda yakin ingin menghapus <strong>{{ count($deletingVisitNumbers) }} registrasi</strong> yang dipilih?
            @endif
        </x-action-confirmation>
        @endif
    </flux:modal>
</x-jakarta-clock>
