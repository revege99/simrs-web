
<section class="flex min-h-0 flex-1 flex-col" aria-labelledby="doctors-heading">
    <div class="mx-3 flex min-h-0 flex-1 flex-col gap-2 sm:mx-5">
        <details wire:ignore.self x-data x-on:doctor-form-open.window="$el.open = true"
            class="shrink-0 overflow-hidden rounded-[10px] border border-workspace-line bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <summary class="group flex min-h-11 cursor-pointer list-none items-center gap-2 px-4 py-2.5 text-workspace-heading hover:bg-workspace-stripe focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-zinc-100 dark:hover:bg-zinc-800 [&::-webkit-details-marker]:hidden">
                <flux:icon.identification class="size-4 text-teal-700 dark:text-teal-300" />
                <h1 id="doctors-heading" class="text-section-title font-semibold">Form {{ ucfirst($menu) }}</h1>
                <flux:icon.chevron-down class="ms-auto size-4 group-open:rotate-180" />
            </summary>
            <form id="doctor-master-form" wire:submit="{{ $selected === null ? 'save' : 'confirmReplace' }}" class="compact-form max-h-[48dvh] overflow-auto border-t border-workspace-line p-3 dark:border-zinc-700">
                @php
                    $marital = ['BELUM MENIKAH', 'MENIKAH', 'JANDA', 'DUDHA', 'JOMBLO'];
                    $columns = [
                        [
                            ['kd_dokter' => ['Kode Dokter', 20]],
                            ['nm_dokter' => ['Nama Dokter', 50]],
                            ['jk' => ['Jenis Kelamin', ['L' => 'Laki-laki', 'P' => 'Perempuan']], 'gol_drh' => ['Gol. Darah', ['A' => 'A', 'B' => 'B', 'AB' => 'AB', 'O' => 'O', '-' => '-']]],
                            ['tmp_lahir' => ['Tempat Lahir', 20], 'tgl_lahir' => ['Tanggal Lahir', 0]],
                            ['no_ijn_praktek' => ['No. Izin Praktik', 120]],
                        ],
                        [
                            ['agama' => ['Agama', 12], 'stts_nikah' => ['Stts. Nikah', array_combine($marital, $marital)]],
                            ['almt_tgl' => ['Alamat', 60]],
                            ['no_telp' => ['No. Telp', 13], 'email' => ['Email', 70]],
                            ['kd_sps' => ['Spesialis', $specialties]],
                            ['alumni' => ['Alumni', 60]],
                        ],
                        [
                            ['user_key' => ['User iCare', 225]],
                            ['pass_icare' => ['Password iCare', 225]],
                            ['kode_prefix' => ['Prefix', 4]],
                        ],
                    ];
                    if ($menu === 'petugas') {
                        $columns[0][0] = ['kd_dokter' => ['NIP', 20]];
                        $columns[0][1] = ['nm_dokter' => ['Nama Petugas', 50]];
                        $columns[1][3] = ['kd_sps' => ['Jabatan', $specialties]];
                        unset($columns[0][4], $columns[1][4], $columns[2]);
                    }
                @endphp
                <div @class(['grid gap-x-5 gap-y-3', 'xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.2fr)_minmax(0,.8fr)]' => $menu === 'dokter', 'lg:grid-cols-2' => $menu === 'petugas'])>
                    @foreach ($columns as $column)
                        <div class="min-w-0 space-y-2">
                            @foreach ($column as $row)
                                <div @class(['grid items-start gap-2', 'sm:grid-cols-2' => count($row) > 1])>
                                    @foreach ($row as $field => [$label, $definition])
                                        <div class="grid min-w-0 grid-cols-[5.5rem_minmax(0,1fr)] items-center gap-2">
                                            <label for="doctor-{{ $field }}" class="text-compact-table font-[550] text-workspace-secondary dark:text-zinc-200">{{ $label }}</label>
                                            @if ($field === 'kd_dokter')
                                                <div class="flex min-w-0 items-center gap-2">
                                                    <flux:input id="doctor-kd_dokter" :value="$form['kd_dokter'] ?? ''" class="min-w-0 max-w-32" readonly />
                                                    <flux:button type="button" size="xs" icon="paper-clip" :aria-label="'Pilih pegawai untuk '.$menu.' baru'"
                                                        :title="'Pilih pegawai untuk '.$menu.' baru'" aria-haspopup="dialog" wire:click="openEmployeePicker"
                                                        :disabled="$unavailable" class="shrink-0 enabled:cursor-pointer" />
                                                </div>
                                            @elseif (is_iterable($definition))
                                                <flux:select id="doctor-{{ $field }}" wire:model="form.{{ $field }}">
                                                    <option value="">Pilih</option>
                                                    @foreach ($definition as $code => $name)
                                                        <option value="{{ $code }}">{{ $field === 'kd_sps' ? $code.' — '.$name : $name }}</option>
                                                    @endforeach
                                                </flux:select>
                                            @else
                                                <flux:input id="doctor-{{ $field }}" :type="match ($field) { 'tgl_lahir' => 'date', 'pass_icare' => 'password', default => 'text' }"
                                                    wire:model="form.{{ $field }}" :maxlength="$definition ?: null" :class="$field === 'kode_prefix' ? 'w-20!' : null"
                                                    :placeholder="$field === 'pass_icare' && $selected !== null ? 'Isi untuk mengganti' : null" />
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </form>
        </details>
        <section aria-label="Daftar {{ $menu }}" class="visit-list-panel">
            @if ($unavailable)
                <p role="status" class="p-3 text-compact-table">Data {{ $menu }} Khanza sementara tidak dapat dimuat.</p>
            @else
                <flux:table :aria-label="'Daftar '.$menu" container:class="visit-table-container"
                    class="compact-table striped-table table-auto! whitespace-nowrap [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
                    <flux:table.columns sticky>
                        <flux:table.column class="w-9"><span class="sr-only">Pilih</span></flux:table.column>
                        @foreach ($menu === 'dokter' ? ['Kode Dokter', 'Nama Dokter', 'Spesialis', 'No. Izin Praktik', 'No. Telp', 'Prefix', 'Status'] : ['NIP', 'Nama Petugas', 'Jabatan', 'No. Telp', 'Status'] as $label)
                            <flux:table.column>{{ $label }}</flux:table.column>
                        @endforeach
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($rows as $doctor)
                            <flux:table.row wire:key="master-doctor-{{ $doctor->kd_dokter }}" wire:click="pickDoctor(@js($doctor->kd_dokter))"
                                class="cursor-pointer hover:bg-teal-50! dark:hover:bg-teal-950!">
                                <flux:table.cell>
                                    <input type="checkbox" wire:model.live="checked" value="{{ $doctor->kd_dokter }}" x-on:click.stop
                                        aria-label="Pilih {{ $doctor->nm_dokter }}" class="size-4 cursor-pointer align-middle accent-teal-700">
                                </flux:table.cell>
                                <flux:table.cell>{{ $doctor->kd_dokter }}</flux:table.cell>
                                <flux:table.cell>
                                    <button type="button" wire:click.stop="pickDoctor(@js($doctor->kd_dokter))" class="cursor-pointer rounded font-semibold focus-visible:outline-2 focus-visible:outline-teal-600">{{ $doctor->nm_dokter }}</button>
                                </flux:table.cell>
                                <flux:table.cell>{{ $specialties[$doctor->kd_sps] ?? $doctor->kd_sps }}</flux:table.cell>
                                @if ($menu === 'dokter')
                                    <flux:table.cell>{{ $doctor->no_ijn_praktek }}</flux:table.cell>
                                @endif
                                <flux:table.cell>{{ $doctor->no_telp }}</flux:table.cell>
                                @if ($menu === 'dokter')
                                    <flux:table.cell>{{ $prefixes[$doctor->kd_dokter] ?? '—' }}</flux:table.cell>
                                @endif
                                <flux:table.cell>{{ (string) $doctor->status === '1' ? 'Aktif' : 'Nonaktif' }}</flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell :colspan="$menu === 'dokter' ? 8 : 6">Data {{ $menu }} tidak ditemukan.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            @endif
        </section>
    </div>
    <x-medicine-footer :label="'Tindakan '.$menu" refresh-action="$refresh" :refresh-label="'Segarkan daftar '.$menu">
        <x-slot:search>
            <flux:input type="search" :placeholder="$menu === 'dokter' ? 'Cari dokter atau prefix' : 'Cari NIP atau nama petugas'" :aria-label="'Cari '.$menu" maxlength="100"
                class="w-48 min-w-0 max-w-full sm:w-72 [&_input]:h-6!" wire:model.live.debounce.300ms="search" />
        </x-slot:search>
        <x-slot:actions>
            <flux:button type="submit" form="doctor-master-form" size="xs" icon="check" variant="primary" :disabled="$selected !== null || $unavailable"
                class="text-compact-table! enabled:cursor-pointer">Simpan</flux:button>
            <flux:button type="submit" form="doctor-master-form" size="xs" icon="pencil-square" :disabled="$selected === null || $unavailable"
                class="border-amber-300! text-compact-table! text-amber-700! enabled:cursor-pointer dark:text-amber-300!">Ganti</flux:button>
            <flux:button type="button" wire:click="confirmDelete" size="xs" icon="trash" :disabled="$checked === [] || $unavailable"
                class="border-rose-300! text-compact-table! text-rose-700! enabled:cursor-pointer dark:text-rose-300!">Hapus</flux:button>
        </x-slot:actions>
    </x-medicine-footer>
    <flux:modal name="doctor-employee-picker" wire:close="closeEmployeePicker" aria-labelledby="doctor-employee-heading" class="w-full max-w-lg!">
        @if ($employeePickerOpen)
            <div class="compact-form space-y-3">
                <flux:heading id="doctor-employee-heading">Pilih Pegawai</flux:heading>
                <flux:input type="search" aria-label="Cari pegawai" placeholder="Cari NIK atau nama pegawai" maxlength="100"
                    wire:model.live.debounce.300ms="employeeSearch" autofocus />
                <div class="max-h-[48dvh] overflow-auto rounded-md border border-workspace-line dark:border-zinc-700">
                    @forelse ($employees as $employee)
                        <button type="button" wire:key="doctor-employee-{{ $employee->nik }}" wire:click="pickEmployee(@js($employee->nik))"
                            class="grid w-full cursor-pointer grid-cols-[6rem_minmax(0,1fr)] gap-2 border-b border-workspace-line px-3 py-2 text-left text-compact-table last:border-b-0 hover:bg-teal-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-teal-600 dark:border-zinc-700 dark:hover:bg-teal-950">
                            <span>{{ $employee->nik }}</span>
                            <span class="font-semibold">{{ $employee->nama }}</span>
                        </button>
                    @empty
                        <p class="p-3 text-compact-table" role="status">Pegawai tidak ditemukan.</p>
                    @endforelse
                </div>
                @if ($employees instanceof \Illuminate\Contracts\Pagination\Paginator)
                    <flux:pagination :paginator="$employees" />
                @endif
            </div>
        @endif
    </flux:modal>
    <flux:modal name="confirm-doctor-replace" wire:close="cancelReplace" aria-labelledby="doctor-replace-heading" class="w-full max-w-md!">
        @if ($pending !== null)
            <x-action-confirmation heading-id="doctor-replace-heading" :heading="'Konfirmasi perubahan '.$menu"
                confirm-label="Ya, ganti" confirm-action="replace">
                Simpan perubahan untuk <strong>{{ $pending['nm_dokter'] }}</strong>?
            </x-action-confirmation>
        @endif
    </flux:modal>
    <flux:modal name="confirm-staff-delete" wire:close="cancelDelete" aria-labelledby="staff-delete-heading" class="w-full max-w-md!">
        @if ($pendingDeletion !== [])
            <x-action-confirmation heading-id="staff-delete-heading" heading="Konfirmasi penghapusan" confirm-label="Ya, hapus"
                confirm-action="deleteSelected" :danger="true" :error="$errors->first('deletion')">
                Hapus {{ count($pendingDeletion) }} {{ $menu }} yang dicentang?
            </x-action-confirmation>
        @endif
    </flux:modal>
</section>
