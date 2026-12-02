
<div class="grid min-h-0 flex-1 items-start gap-3 lg:grid-cols-2 lg:items-stretch" x-data>
    <section aria-labelledby="practice-schedule-title" class="visit-list-panel">
        <details wire:ignore.self class="shrink-0 border-b border-workspace-line dark:border-zinc-700"
            x-on:practice-schedule-open.window="$el.open = true">
            <summary class="group flex min-h-11 cursor-pointer list-none items-center gap-2 bg-workspace-stripe px-4 py-2 text-workspace-heading focus-visible:outline-2 focus-visible:outline-teal-600 dark:bg-zinc-800 dark:text-zinc-100 [&::-webkit-details-marker]:hidden">
                <flux:icon.calendar-days class="size-4 text-teal-700 dark:text-teal-300" />
                <h1 id="practice-schedule-title" class="text-section-title font-semibold">Jadwal Praktik Dokter</h1>
                <flux:icon.chevron-down class="ms-auto size-4 group-open:rotate-180" />
            </summary>
            <form id="practice-schedule-form" wire:submit="confirmScheduleSave" class="compact-form max-h-[45dvh] space-y-2 overflow-auto p-3">
                @php($options = $this->options)
                @php($rowClass = 'grid grid-cols-[5rem_minmax(0,1fr)] items-center gap-2')
                @php($labelClass = 'text-compact-table font-[550] text-workspace-secondary dark:text-zinc-200')
                <div class="{{ $rowClass }}">
                    <label for="practice-doctor" class="{{ $labelClass }}">Dokter</label>
                    <flux:select id="practice-doctor" wire:model="doctor">
                        <flux:select.option value="">Pilih dokter</flux:select.option>
                        @foreach ($options['doctors'] as $code => $name)
                            <flux:select.option :value="(string) $code">{{ $name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:error name="doctor" />
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <div class="{{ $rowClass }}">
                        <label for="practice-day" class="{{ $labelClass }}">Hari Kerja</label>
                        <flux:select id="practice-day" wire:model="day" class="w-28!">
                            <flux:select.option value="">Pilih hari</flux:select.option>
                            @foreach ($options['days'] as $code => $label)
                                <flux:select.option :value="$code">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label for="practice-start" class="{{ $labelClass }}">Jam</label>
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <flux:input id="practice-start" aria-label="Jam mulai" type="time" wire:model="startsAt" class="w-24!" />
                            <span>s.d.</span>
                            <flux:input aria-label="Jam selesai" type="time" wire:model="endsAt" class="w-24!" />
                        </div>
                    </div>
                </div>
                <flux:error name="day" />
                <flux:error name="startsAt" />
                <flux:error name="endsAt" />
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <div class="{{ $rowClass }}">
                        <label for="practice-quota" class="{{ $labelClass }}">Kuota</label>
                        <flux:input id="practice-quota" type="text" inputmode="numeric" wire:model="quota" class="w-16!" />
                    </div>
                    <div class="flex min-w-48 flex-1 items-center gap-2">
                        <label for="practice-clinic" class="{{ $labelClass }}">Mapping Poli</label>
                        <flux:select id="practice-clinic" wire:model="clinic">
                            <flux:select.option value="">Pilih poli Khanza</flux:select.option>
                            @foreach ($options['clinics'] as $clinicOption)
                                <flux:select.option :value="$clinicOption->kd_poli">
                                    {{ $clinicOption->nm_poli }}{{ $clinicOption->kd_poli_bpjs ? ' · BPJS '.$clinicOption->kd_poli_bpjs : '' }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                </div>
                <flux:error name="quota" />
                <flux:error name="clinic" />
                <flux:error name="schedule" />
            </form>
        </details>
        <flux:table :paginate="$this->schedules" aria-label="Daftar jadwal praktik Khanza" class="compact-table striped-table table-auto!" container:class="visit-table-container max-h-[55dvh] lg:max-h-none">
            <flux:table.columns>
                <flux:table.column class="w-8"><span class="sr-only">Pilih jadwal</span></flux:table.column>
                @foreach (['Dokter', 'Hari Kerja', 'Jam Mulai', 'Jam Selesai', 'Kuota', 'Poli'] as $label)
                    <flux:table.column>{{ $label }}</flux:table.column>
                @endforeach
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->schedules as $record)
                    <flux:table.row wire:key="jadwal-{{ $record->kd_dokter }}-{{ $record->hari_kerja }}-{{ $record->jam_mulai }}"
                        wire:click="selectSchedule(@js($record->kd_dokter), @js($record->hari_kerja), @js($record->jam_mulai))"
                        class="cursor-pointer hover:bg-teal-50! focus-within:bg-teal-50! dark:hover:bg-teal-950! dark:focus-within:bg-teal-950!">
                        <flux:table.cell>
                            <input type="checkbox" wire:model="checkedSchedules" x-on:click.stop
                                value="{{ json_encode([$record->kd_dokter, $record->hari_kerja, $record->jam_mulai], JSON_THROW_ON_ERROR) }}"
                                aria-label="Centang jadwal {{ $record->nm_dokter ?? $record->kd_dokter }}, {{ $record->hari_kerja }} {{ $record->jam_mulai }}"
                                class="size-4 cursor-pointer align-middle accent-teal-700" />
                        </flux:table.cell>
                        <flux:table.cell>
                            <button type="button" class="cursor-pointer rounded text-start font-semibold focus-visible:outline-2 focus-visible:outline-teal-600">
                                {{ $record->nm_dokter ?? $record->kd_dokter }}
                            </button>
                        </flux:table.cell>
                        <flux:table.cell>{{ $options['days'][$record->hari_kerja] ?? $record->hari_kerja }}</flux:table.cell>
                        <flux:table.cell>{{ substr($record->jam_mulai, 0, 5) }}</flux:table.cell>
                        <flux:table.cell>{{ substr($record->jam_selesai, 0, 5) }}</flux:table.cell>
                        <flux:table.cell>{{ $record->kuota }}</flux:table.cell>
                        <flux:table.cell>{{ $record->nm_poli ?? $record->kd_poli }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="7">Belum ada jadwal praktik.</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
        <footer aria-label="Tindakan Jadwal Praktik" class="flex shrink-0 flex-wrap justify-end gap-2 border-t border-workspace-line bg-white px-3 py-2.5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:error name="checkedSchedules" class="basis-full" />
            @if ($selectedSchedule !== null)
                <flux:button type="button" size="sm" wire:click="clearSchedule" class="me-auto enabled:cursor-pointer">Batal</flux:button>
            @endif
            <flux:button :type="$selectedSchedule === null ? 'submit' : 'button'" form="practice-schedule-form" x-on:click="$dispatch('practice-schedule-open')" size="sm" variant="primary" icon="check"
                :disabled="$selectedSchedule !== null" class="enabled:cursor-pointer">Simpan</flux:button>
            <flux:button :type="$selectedSchedule !== null ? 'submit' : 'button'" form="practice-schedule-form" x-on:click="$dispatch('practice-schedule-open')" size="sm" icon="pencil-square"
                :disabled="$selectedSchedule === null" class="enabled:cursor-pointer">Ganti</flux:button>
            <flux:button type="button" size="sm" variant="danger" icon="trash" wire:click="confirmScheduleDeletion"
                x-bind:disabled="$wire.checkedSchedules.length === 0" class="enabled:cursor-pointer">Hapus</flux:button>
        </footer>
    </section>

    <section aria-labelledby="antrol-clinics-title" class="visit-list-panel">
        <div class="visit-list-toolbar">
            <h2 id="antrol-clinics-title" class="text-section-title font-semibold">Jadwal Dokter Antrol</h2>
        </div>
        <form wire:submit="fetchClinics" class="compact-form flex flex-wrap items-center gap-2 p-3">
            <label for="antrol-reference-date" class="text-compact-table font-[550] text-workspace-secondary dark:text-zinc-200">Tanggal</label>
            <flux:input id="antrol-reference-date" type="date" wire:model="date" class="w-36!" />
            <flux:button type="submit" size="sm" icon="check" aria-label="Ambil jadwal dokter Antrol" title="Ambil jadwal dokter Antrol" class="h-[30px]! enabled:cursor-pointer" />
            <flux:error name="date" class="basis-full" />
        </form>
        @if ($antrolResult !== null)
            @if ($antrolResult['outcome'] === 'success')
                <flux:table aria-labelledby="antrol-clinics-title" class="compact-table striped-table table-auto!" container:class="visit-table-container max-h-[55dvh] lg:max-h-none">
                    <flux:table.columns>
                        <flux:table.column>Kode Unit</flux:table.column>
                        <flux:table.column>Nama Unit</flux:table.column>
                        <flux:table.column>Kode Dokter</flux:table.column>
                        <flux:table.column>Nama Dokter</flux:table.column>
                        <flux:table.column>Jam Praktik</flux:table.column>
                        <flux:table.column>Kapasitas</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($antrolResult['doctors'] as $item)
                            <flux:table.row>
                                <flux:table.cell>{{ $item['unit_code'] }}</flux:table.cell>
                                <flux:table.cell>{{ $item['unit_name'] }}</flux:table.cell>
                                <flux:table.cell>{{ $item['code'] }}</flux:table.cell>
                                <flux:table.cell>{{ $item['name'] }}</flux:table.cell>
                                <flux:table.cell>{{ $item['hours'] !== '' ? $item['hours'] : '—' }}</flux:table.cell>
                                <flux:table.cell>{{ $item['capacity'] !== '' ? $item['capacity'] : '—' }}</flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="6">Tidak ada referensi untuk tanggal ini.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
                @foreach ($antrolResult['failures'] as $failure)
                    <p class="break-all px-3 pt-2 text-xs text-rose-700 dark:text-rose-300">Jadwal dokter untuk poli {{ $failure['clinic'] }} gagal dimuat. Ref. {{ $failure['reference'] }}</p>
                @endforeach
            @else
                <p class="px-3 text-xs text-rose-700 dark:text-rose-300" role="alert">{{ match ($antrolResult['outcome']) {
                    'configuration_error' => 'Periksa Base URL HTTPS, Consumer ID, Secret Key, dan User Key Antrol pada pengaturan Bridging.',
                    'connection_error' => 'Server Antrol tidak dapat dihubungi.',
                    'decode_error' => 'Respons Antrol tidak dapat dibaca.',
                    default => 'Antrol tidak mengembalikan data poli.',
                } }}</p>
            @endif
            <p class="break-all p-3 text-compact-table text-workspace-secondary dark:text-zinc-300">
                {{ $antrolResult['date'] }} · HTTP {{ $antrolResult['http_status'] ?? '—' }} · BPJS {{ $antrolResult['bpjs_code'] ?? '—' }} · Ref. {{ $antrolResult['reference'] }}
            </p>
        @endif
    </section>
    <flux:modal name="confirm-practice-schedule" wire:close="cancelConfirmation"
        aria-labelledby="confirm-practice-heading" class="w-full max-w-md!">
        @if ($pendingAction !== null)
            @php($action = match ($pendingAction) {
                'save' => ['Simpan jadwal praktik', 'Ya, simpan', 'saveSchedule'],
                'update' => ['Ganti jadwal praktik', 'Ya, ganti', 'updateSchedule'],
                'delete' => ['Hapus jadwal praktik', 'Ya, hapus', 'deleteSchedule'],
            })
            <x-action-confirmation heading-id="confirm-practice-heading" :heading="$action[0]"
                :confirm-label="$action[1]" :confirm-action="$action[2]" :danger="$pendingAction === 'delete'"
                :error="$errors->first('schedule') ?: $errors->first('startsAt') ?: $errors->first('doctor') ?: $errors->first('clinic')">
                @if ($pendingAction === 'delete')
                    Hapus {{ count($pendingDeletion) }} jadwal yang dicentang dari Khanza?
                @else
                    {{ $pendingAction === 'save' ? 'Simpan' : 'Ganti' }} jadwal {{ $options['doctors'][$doctor] ?? $doctor }}
                    pada hari {{ $options['days'][$day] ?? $day }}, pukul {{ $startsAt }}–{{ $endsAt }}?
                @endif
            </x-action-confirmation>
        @endif
    </flux:modal>
</div>
