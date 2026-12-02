
<section aria-label="Master Pegawai" class="flex min-h-0 flex-1 flex-col">
    <div class="mx-3 flex min-h-0 flex-1 flex-col sm:mx-5">
        <div class="visit-list-panel">
            <div class="visit-list-toolbar">
                <div role="group" aria-label="Tampilan pegawai" class="inline-flex gap-0.5 rounded-lg border border-workspace-line bg-workspace-stripe p-0.5 dark:bg-zinc-800">
                    @foreach (['input' => ['Input', 'pencil-square'], 'data' => ['Data', 'list-bullet']] as $key => [$label, $icon])
                        <button type="button" wire:click="$set('tab', '{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}"
                            @class(['flex h-6 cursor-pointer items-center gap-1.5 rounded-md px-3 text-compact-table font-semibold focus-visible:outline-2 focus-visible:outline-teal-600', 'workspace-active' => $tab === $key])>
                            <flux:icon :name="$icon" class="size-3.5" />{{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>
            @if ($unavailable)
                <p role="status" class="p-3 text-compact-table">Data pegawai Khanza sementara tidak dapat dimuat.</p>
            @elseif ($tab === 'input')
                <form id="employee-master-form" wire:submit="saveEmployee" class="compact-form min-h-0 flex-1 overflow-auto p-3">
                    <div class="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                        @foreach ($fields as $group => $definitions)
                            <fieldset class="min-w-0 space-y-2">
                                <legend class="mb-2 text-section-title font-semibold">{{ $group }}</legend>
                                @foreach ($definitions as $key => [$label, $type])
                                    <div class="grid grid-cols-[8rem_minmax(0,1fr)] items-center gap-2">
                                        <label for="employee-{{ $key }}" class="text-compact-table">{{ $label }}</label>
                                        @if (isset($options[$key]))
                                            <flux:select id="employee-{{ $key }}" wire:model="form.{{ $key }}">
                                                <option value="">Pilih</option>
                                                @foreach ($options[$key] as $value => $name)
                                                    <option value="{{ $value }}">{{ $name }}</option>
                                                @endforeach
                                            </flux:select>
                                        @else
                                            <flux:input id="employee-{{ $key }}" wire:model="form.{{ $key }}"
                                                :type="$type === 'date' ? 'date' : 'text'" :maxlength="is_int($type) ? $type : null"
                                                :inputmode="in_array($type, ['tiny', 'integer', 'decimal'], true) ? ($type === 'decimal' ? 'decimal' : 'numeric') : null"
                                                :readonly="$key === 'nik' && $selected !== null" />
                                        @endif
                                    </div>
                                @endforeach
                            </fieldset>
                        @endforeach
                    </div>
                </form>
            @else
                <flux:table aria-label="Data pegawai" container:class="visit-table-container"
                    class="compact-table striped-table table-auto! whitespace-nowrap [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
                    <flux:table.columns sticky>
                        @foreach (['NIK Pegawai', 'Nama Pegawai', 'Jenis Kelamin', 'Jabatan', 'Departemen', 'Status'] as $column)
                            <flux:table.column>{{ $column }}</flux:table.column>
                        @endforeach
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($rows as $employee)
                            <flux:table.row wire:key="employee-master-{{ $employee->nik }}" wire:click="selectEmployee(@js($employee->nik))"
                                class="cursor-pointer hover:bg-teal-50! dark:hover:bg-teal-950!">
                                <flux:table.cell>{{ $employee->nik }}</flux:table.cell>
                                <flux:table.cell>
                                    <button type="button" wire:click.stop="selectEmployee(@js($employee->nik))" class="cursor-pointer rounded font-semibold focus-visible:outline-2 focus-visible:outline-teal-600">{{ $employee->nama }}</button>
                                </flux:table.cell>
                                @foreach (['jk', 'jbtn', 'departemen', 'stts_aktif'] as $field)
                                    <flux:table.cell>{{ $employee->{$field} }}</flux:table.cell>
                                @endforeach
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="6">Pegawai tidak ditemukan.</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
                <flux:pagination :paginator="$rows" class="px-3 pb-2" />
            @endif
        </div>
    </div>
    <footer aria-label="Tindakan pegawai" class="compact-form flex shrink-0 flex-wrap items-center gap-2 border-t border-workspace-line bg-white px-3 py-2 sm:px-5 dark:border-zinc-700 dark:bg-zinc-900">
        @if ($tab === 'input')
            <flux:button type="submit" form="employee-master-form" size="xs" icon="check" variant="primary" :disabled="$unavailable"
                class="text-compact-table! enabled:cursor-pointer">{{ $selected === null ? 'Simpan' : 'Simpan perubahan' }}</flux:button>
            @if ($selected !== null)
                <flux:button type="button" size="xs" icon="plus" wire:click="newEmployee" class="cursor-pointer text-compact-table!">Pegawai baru</flux:button>
            @endif
        @else
            <flux:input type="search" aria-label="Cari pegawai" placeholder="Cari NIK atau nama pegawai" maxlength="100"
                class="w-48 min-w-0 max-w-full sm:w-72 [&_input]:h-6!" wire:model.live.debounce.300ms="search" />
        @endif
        <flux:button :href="route('dashboard')" size="xs" class="cursor-pointer text-compact-table!">Keluar</flux:button>
    </footer>
</section>
