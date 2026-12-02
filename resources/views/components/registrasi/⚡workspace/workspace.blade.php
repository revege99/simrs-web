<x-jakarta-clock time="registrationTime" running="registrationClockRunning"
    x-on:registration-focus="requestAnimationFrame(() => document.getElementById($event.detail.target)?.focus())"
    class="flex h-full min-w-0 flex-col gap-2 sm:gap-3"
>
    @php($canManageVisits = auth()->user()->can('manage-khanza-registration'))
    @error('visitAction')
        <p role="alert" class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
    @enderror


    <section aria-label="Pasien terdaftar" class="visit-list-panel">
        <div class="visit-list-toolbar">
            <flux:button type="button" size="sm" icon="user-plus" aria-haspopup="dialog" wire:click="openRegistration"
                class="cursor-pointer border-workspace-active! bg-workspace-active! text-xs! font-semibold! text-white! hover:border-workspace-active-hover! hover:bg-workspace-active-hover!">Input Pasien</flux:button>

            <x-visit-filters :options="$this->visitFilterOptions" label="Filter pasien terdaftar" />
        </div>

        @php($visits = $this->visits)
        @if ($visits === null)
            <flux:text role="status" class="px-[15px] pb-2.5">Daftar kunjungan Khanza sementara tidak dapat dimuat.</flux:text>
        @else
            <flux:table aria-label="Daftar pasien terdaftar" class="compact-table striped-table table-auto!" container:class="visit-table-container">
                <flux:table.columns sticky>
                    <flux:table.column>No. Registrasi</flux:table.column>
                    <flux:table.column>No. Rawat</flux:table.column>
                    <flux:table.column>Tanggal Registrasi</flux:table.column>
                    <flux:table.column>Jam Registrasi</flux:table.column>
                    <flux:table.column>No. Rekam Medis</flux:table.column>
                    <flux:table.column>Nama Pasien</flux:table.column>
                    <flux:table.column>Dokter</flux:table.column>
                    <flux:table.column>Unit/Poli</flux:table.column>
                    <flux:table.column>Jenis Bayar</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                    @if ($canManageVisits)
                        <flux:table.column align="end" sticky>Aksi</flux:table.column>
                    @endif
                </flux:table.columns>
                <flux:table.rows>
                    @forelse ($visits as $visit)
                        <flux:table.row wire:key="visit-{{ $visit->no_rawat }}">
                            <flux:table.cell>{{ $visit->no_reg ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->no_rawat }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->tgl_registrasi }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->jam_reg ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->no_rkm_medis ?? '—' }}</flux:table.cell>
                            <flux:table.cell><span class="font-[550] text-workspace-heading dark:text-slate-200">{{ $visit->nm_pasien ?? '—' }}</span></flux:table.cell>
                            <flux:table.cell>{{ $visit->nm_dokter ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->nm_poli ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->png_jawab ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $visit->stts ?? '—' }}</flux:table.cell>
                            @if ($canManageVisits)
                                <flux:table.cell align="end" sticky class="bg-white dark:bg-zinc-900">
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
                            <flux:table.cell :colspan="$canManageVisits ? 11 : 10" class="py-5">Tidak ada kunjungan yang sesuai dengan filter.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        @endif
    </section>

    <flux:modal name="registration-input" :closable="false" :dismissible="false"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'registration-dialog-title')"
        x-bind:class="{ 'registration-search-open': $wire.patientSearchOpen, 'registration-confirmation-open': $wire.confirmingVisitUpdate }"
        x-on:keydown.escape.capture="
            if ($wire.patientSearchOpen || $wire.confirmingVisitUpdate) {
                $event.preventDefault();
                $event.stopPropagation();
                $wire.patientSearchOpen ? $wire.closePatientSearch() : $wire.cancelVisitUpdate();
            }
        "
        class="max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[50rem] overflow-y-auto overscroll-contain p-4 sm:p-5 [ui-modal.registration-confirmation-open_&]:max-w-[25rem] [ui-modal.registration-search-open_&]:max-w-[72rem]">
        @unless ($confirmingVisitUpdate)
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 id="registration-dialog-title" class="text-section-title font-semibold text-[#315175] dark:text-slate-200">
                    {{ $patientSearchOpen ? 'Cari pasien' : ($editingVisitNumber !== null ? 'Edit Registrasi' : 'Input Pasien') }}
                </h2>
                @if ($patientSearchOpen)
                    <flux:button type="button" size="sm" icon="arrow-left" wire:click="closePatientSearch" class="h-[30px]! text-xs!">Kembali ke form</flux:button>
                @endif
            </div>
        @endunless

        @if ($patientSearchOpen)
            <div wire:key="registration-search-step" class="space-y-3">
                <div class="compact-form max-w-sm">
                    <flux:input id="registration-patient-search" type="search" label="No. Rekam Medis atau Nama Pasien" placeholder="Ketik No. Rekam Medis atau nama" wire:model.live.debounce.300ms="patientSearch" maxlength="75" />
                </div>
                @error('medicalRecordNumber')
                    <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                @enderror

                @php($patients = $this->patients)
                @if ($patients === null)
                    <flux:text role="status">Daftar pasien Khanza sementara tidak dapat dimuat.</flux:text>
                @else
                    <flux:table :paginate="$patients" class="compact-table table-auto!" aria-labelledby="registration-dialog-title">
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
                                <flux:table.row wire:key="patient-{{ $patient->no_rkm_medis }}"
                                    wire:click="selectPatient(@js($patient->no_rkm_medis))"
                                    class="cursor-pointer hover:bg-teal-50 focus-within:bg-teal-50 dark:hover:bg-teal-950 dark:focus-within:bg-teal-950">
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
                                </flux:table.row>
                            @empty
                                <flux:table.row>
                                    <flux:table.cell colspan="8" class="py-5">Pasien tidak ditemukan.</flux:table.cell>
                                </flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                @endif
            </div>
        @elseif ($confirmingVisitUpdate)
            <x-action-confirmation
                wire:key="registration-confirm-update"
                heading-id="registration-dialog-title"
                heading="Konfirmasi perubahan"
                confirm-label="Ya, ganti"
                confirm-action="updateVisit"
                cancel-action="cancelVisitUpdate"
                cancel-id="registration-cancel-update"
            >
                Apakah Anda yakin ingin mengubah registrasi <strong>{{ $editingVisitNumber }}</strong>?
            </x-action-confirmation>
        @else
            @php($options = $this->options)
            <form wire:key="registration-form-step" wire:submit="saveRegistration" class="compact-form space-y-4">
                @error('saveRegistration')
                    <p role="alert" class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                @enderror
                @error('visitAction')
                    <p role="alert" class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                @enderror
                @if ($editingVisitNumber !== null && $editingVisitStatus !== '')
                    <flux:badge size="sm">{{ $editingVisitStatus }}</flux:badge>
                @endif
                @if ($medicalRecordNumber !== '' && $patientName === '')
                    <flux:text role="status" size="sm">Nama pasien belum tercatat di Khanza untuk nomor rekam medis ini.</flux:text>
                @endif
                @if ($options === null)
                    <flux:text role="status">Pilihan dokter, poli, dan penjamin sementara tidak dapat dimuat dari Khanza.</flux:text>
                @endif

                <div class="grid gap-4 lg:grid-cols-2">
                    <fieldset class="min-w-0">
                        <legend class="mb-2 text-compact-table font-semibold text-workspace-heading dark:text-slate-200">Data registrasi</legend>
                        <div class="grid gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                            <flux:input label="No. Registrasi" wire:model="registrationNumber" maxlength="8" :placeholder="$doctorCode === '' ? 'Pilih dokter terlebih dahulu' : null" />
                            <flux:input label="No. Rawat" wire:model="visitNumber" maxlength="17" />
                            <flux:input label="Tanggal Registrasi" type="date" wire:model.live.change="registrationDate" />
                            <div class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2">
                                <flux:input label="Jam Registrasi" type="time" step="1" wire:model="registrationTime" x-bind:readonly="$wire.registrationClockRunning" />
                                <div class="grid size-[30px] place-items-center">
                                    <flux:checkbox aria-label="Jalankan jam registrasi otomatis" title="Jalankan jam registrasi otomatis" wire:model="registrationClockRunning" class="mt-0!" />
                                </div>
                            </div>
                            <flux:select id="registration-doctor" label="Dokter Tujuan" wire:model.live.change="doctorCode">
                                <flux:select.option value="">Pilih dokter</flux:select.option>
                                @foreach ($options['doctors'] ?? [] as $code => $name)
                                    <flux:select.option :value="$code" wire:key="doctor-{{ $code }}">{{ $name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:select id="registration-clinic" label="Unit/Poli Tujuan" wire:model="clinicCode">
                                <flux:select.option value="">Pilih unit/poli</flux:select.option>
                                @foreach ($options['clinics'] ?? [] as $code => $name)
                                    <flux:select.option :value="$code" wire:key="clinic-{{ $code }}">{{ $name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                    </fieldset>

                    <fieldset class="min-w-0">
                        <legend class="mb-2 text-compact-table font-semibold text-workspace-heading dark:text-slate-200">Data pasien dan pembayaran</legend>
                        <div class="grid gap-x-3.5 gap-y-2.5 sm:grid-cols-2">
                            <div class="flex min-w-0 items-end gap-2">
                                <div class="min-w-0 flex-1">
                                    <flux:input label="No. Rekam Medis" :value="$medicalRecordNumber" readonly />
                                    <flux:error name="medicalRecordNumber" />
                                </div>
                                <flux:button type="button" size="sm" icon="magnifying-glass" aria-label="Cari pasien" id="registration-open-patient-search" wire:click="openPatientSearch" autofocus class="size-[30px]! cursor-pointer border-[#dfe6f0] text-[#4d7bc8] dark:border-zinc-700 dark:text-blue-200" />
                            </div>
                            <flux:input label="Nama Pasien" :value="$patientName" :placeholder="$medicalRecordNumber !== '' ? 'Belum tercatat di Khanza' : null" readonly />
                            <flux:input id="registration-guarantor" label="Penanggung Jawab" wire:model="guarantor" maxlength="100" />
                            <flux:select id="registration-payer" label="Jenis Bayar" wire:model="payerCode">
                                <flux:select.option value="">Pilih penjamin</flux:select.option>
                                @if ($payerCode !== '' && $options !== null && ! $options['payers']->has($payerCode))
                                    <flux:select.option :value="$payerCode">Penjamin pasien ({{ $payerCode }})</flux:select.option>
                                @endif
                                @foreach ($options['payers'] ?? [] as $code => $name)
                                    <flux:select.option :value="$code" wire:key="payer-{{ $code }}">{{ $name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:input id="registration-card" label="No. Kartu" :value="$cardNumber" readonly />
                        </div>
                    </fieldset>
                </div>

                <div class="flex flex-wrap items-center gap-2 border-t border-[#e5edf8] pt-2 dark:border-zinc-800">
                    <flux:button type="submit" size="sm" variant="primary" class="h-[30px]! bg-[#2a64e9]! text-xs! text-white! enabled:cursor-pointer" :disabled="$editingVisitNumber !== null">Simpan</flux:button>
                    @if ($editingVisitNumber !== null)
                        <flux:button id="registration-request-update" type="button" size="sm" wire:click="confirmVisitUpdate" class="h-[30px]! text-xs! enabled:cursor-pointer">Ganti</flux:button>
                    @endif
                    <flux:modal.close>
                        <flux:button type="button" size="sm" class="ms-auto h-[30px]! text-xs! enabled:cursor-pointer">Tutup</flux:button>
                    </flux:modal.close>
                </div>
            </form>
        @endif
    </flux:modal>

    <flux:modal name="registration-delete" :closable="false" wire:close="cancelVisitDeletion"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'registration-delete-title')"
        class="w-[calc(100%-2rem)] max-w-[25rem] p-4 sm:p-5">
        <x-action-confirmation
            heading-id="registration-delete-title"
            heading="Konfirmasi hapus"
            confirm-label="Ya, hapus"
            confirm-action="deleteVisit"
            :danger="true"
            :error="$errors->first('visitAction')"
        >
            Apakah Anda yakin ingin menghapus registrasi <strong>{{ $deletingVisitNumber }}</strong>?
        </x-action-confirmation>
    </flux:modal>
</x-jakarta-clock>
