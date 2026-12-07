<details open wire:ignore.self id="registration-accordion"
    x-data x-on:registration-form-open.window="$el.open = true"
    class="shrink-0 overflow-hidden rounded-[10px] border border-workspace-line bg-white dark:border-zinc-700 dark:bg-zinc-900">
    <summary class="group flex min-h-11 cursor-pointer list-none items-center gap-2 px-4 py-2.5 text-workspace-heading hover:bg-workspace-stripe focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-zinc-100 dark:hover:bg-zinc-800 [&::-webkit-details-marker]:hidden">
        <flux:icon.clipboard-document-list class="size-4 text-teal-700 dark:text-teal-300" />
        <span class="text-section-title font-semibold">{{ $editingVisitNumber === null ? 'Input Pasien' : ($canManageVisits ? 'Edit Registrasi' : 'Detail Registrasi') }}</span>
        @if ($editingVisitNumber !== null && $editingVisitStatus !== '')
            <flux:badge size="sm">{{ $editingVisitStatus }}</flux:badge>
        @endif
        <flux:icon.chevron-down class="ms-auto size-4 group-open:rotate-180" />
    </summary>
    <form id="registration-form" wire:submit="saveRegistration" x-on:submit="$el.closest('details').open = true"
        class="compact-form max-h-[48dvh] space-y-2 overflow-auto border-t border-workspace-line px-3 py-2 dark:border-zinc-700">
        @php($options = $this->options)
        @php($field = 'grid grid-cols-[6.5rem_minmax(0,1fr)] items-center gap-2 sm:grid-cols-[8rem_minmax(0,1fr)]')
        @php($label = 'text-compact-table font-[550] text-workspace-secondary dark:text-zinc-200')

        @if ($medicalRecordNumber !== '' && $patientName === '')
            <flux:text role="status" size="sm">Nama pasien belum tercatat di Khanza untuk nomor rekam medis ini.</flux:text>
        @endif
        @if ($options === null)
            <flux:text role="status">Pilihan dokter, poli, dan penjamin sementara tidak dapat dimuat dari Khanza.</flux:text>
        @endif

        <div class="grid gap-x-5 gap-y-3 lg:grid-cols-2">
            <fieldset aria-label="Data registrasi" @disabled($editingVisitNumber !== null && ! $canManageVisits) class="min-w-0 space-y-2">
                <div class="grid gap-2 xl:grid-cols-2">
                    <div class="{{ $field }} xl:grid-cols-[6.5rem_minmax(0,1fr)]">
                        <label for="registration-number" class="{{ $label }}">No. Registrasi</label>
                        <flux:input id="registration-number" wire:model="registrationNumber" maxlength="8"
                            :placeholder="$doctorCode === '' ? 'Pilih dokter' : null" />
                    </div>
                    <div class="{{ $field }} xl:grid-cols-[4.5rem_minmax(0,1fr)]">
                        <label for="registration-visit" class="{{ $label }}">No. Rawat</label>
                        <flux:input id="registration-visit" wire:model="visitNumber" maxlength="17" />
                    </div>
                    <div class="{{ $field }} xl:grid-cols-[6.5rem_minmax(0,1fr)]">
                        <label for="registration-date" class="{{ $label }}">Tgl. Reg</label>
                        <flux:input id="registration-date" type="date" wire:model.live.change="registrationDate" />
                    </div>
                    <div class="{{ $field }} xl:grid-cols-[4.5rem_minmax(0,1fr)]">
                        <label for="registration-time" class="{{ $label }}">Jam. Reg</label>
                        <div class="flex min-w-0 items-center gap-2">
                            <flux:input id="registration-time" type="time" step="1" wire:model="registrationTime" x-bind:readonly="$wire.registrationClockRunning" />
                            <flux:checkbox aria-label="Jalankan jam registrasi otomatis" title="Jalankan jam registrasi otomatis"
                                wire:model="registrationClockRunning" class="ms-auto mt-0! shrink-0" />
                        </div>
                    </div>
                </div>
                @foreach ([
                    ['doctor', 'Dokter Tujuan', 'doctorCode', $doctorCode, $options['doctors'] ?? []],
                    ['clinic', 'Unit/Poli Tujuan', 'clinicCode', $clinicCode, $options['clinics'] ?? []],
                ] as [$id, $name, $model, $selectedCode, $items])
                    <div class="{{ $field }}">
                        <label for="registration-{{ $id }}" class="{{ $label }}">{{ $name }}</label>
                        <div class="grid min-w-0 grid-cols-[4rem_minmax(0,1fr)] gap-2 sm:grid-cols-[5rem_minmax(0,1fr)]">
                            <flux:input :aria-label="$id === 'doctor' ? 'Kode Dokter' : 'Kode Poli'" :value="$selectedCode"
                                x-bind:value="$wire[@js($model)]" readonly />
                            <flux:select :id="'registration-'.$id" :aria-label="$id === 'doctor' ? 'Nama Dokter' : 'Nama Poli'"
                                wire:model.live.change="{{ $model }}">
                                <flux:select.option value="">{{ $id === 'doctor' ? 'Pilih dokter' : 'Pilih unit/poli' }}</flux:select.option>
                                @if ($selectedCode !== '' && ! isset($items[$selectedCode]))
                                    <flux:select.option :value="$selectedCode">{{ $selectedCode }}</flux:select.option>
                                @endif
                                @foreach ($items as $code => $item)
                                    <flux:select.option :value="$code" wire:key="{{ $id }}-{{ $code }}">{{ $item }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                    </div>
                @endforeach
            </fieldset>

            <fieldset aria-label="Data pasien dan pembayaran" @disabled($editingVisitNumber !== null && ! $canManageVisits) class="min-w-0 space-y-2">
                <div class="{{ $field }}">
                    <label for="registration-medical-record" class="{{ $label }}">No. Rekam Medis</label>
                    <div class="grid min-w-0 grid-cols-[minmax(0,.7fr)_minmax(0,1.3fr)_auto] items-center gap-2 sm:grid-cols-[6rem_minmax(0,1fr)_auto]">
                        <flux:input id="registration-medical-record" :value="$medicalRecordNumber" x-bind:value="$wire.medicalRecordNumber" readonly />
                        <flux:input aria-label="Nama Pasien" placeholder="Nama Pasien" :value="$patientName" x-bind:value="$wire.patientName" readonly />
                        <flux:button type="button" size="sm" icon="paper-clip" aria-label="Cari pasien" id="registration-open-patient-search"
                            title="Cari pasien" wire:click="openPatientSearch" class="size-[30px]! enabled:cursor-pointer" />
                    </div>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <div class="{{ $field }}">
                        <label for="registration-guarantor" class="{{ $label }}">P. Jawab</label>
                        <flux:input id="registration-guarantor" wire:model="guarantor" maxlength="100" />
                    </div>
                    <div class="{{ $field }} sm:grid-cols-[3.5rem_minmax(0,1fr)]">
                        <label for="registration-payer" class="{{ $label }}">J. Bayar</label>
                        <flux:select id="registration-payer" wire:model="payerCode">
                            <flux:select.option value="">Pilih penjamin</flux:select.option>
                            @if ($payerCode !== '' && $options !== null && ! $options['payers']->has($payerCode))
                                <flux:select.option :value="$payerCode">Penjamin pasien ({{ $payerCode }})</flux:select.option>
                            @endif
                            @foreach ($options['payers'] ?? [] as $code => $name)
                                <flux:select.option :value="$code" wire:key="payer-{{ $code }}">{{ filled($name) ? $name : $code }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <div class="{{ $field }}">
                        <label for="registration-card" class="{{ $label }}">No. Kartu</label>
                        <flux:input id="registration-card" :value="$cardNumber" x-bind:value="$wire.cardNumber" readonly />
                    </div>
                    <div class="{{ $field }} sm:grid-cols-[2.5rem_minmax(0,1fr)]">
                        <label for="registration-nik" class="{{ $label }}">NIK</label>
                        <flux:input id="registration-nik" :value="$patientNik" x-bind:value="$wire.patientNik" readonly />
                    </div>
                </div>
                <div class="{{ $field }}">
                    <label for="registration-address" class="{{ $label }}">Alamat</label>
                    <flux:input id="registration-address" :value="$patientAddress" x-bind:value="$wire.patientAddress" readonly />
                </div>
            </fieldset>
        </div>
    </form>
</details>
