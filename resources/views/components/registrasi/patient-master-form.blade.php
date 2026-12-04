@php
    $patientOptions = $this->patientFormOptions ?? [];
    $regionOptions = $this->patientRegionOptions;
    $nextRegion = collect(['provinces', 'regencies', 'districts', 'villages'])->first(fn ($level) => empty($patientRegionIds[$level]));
    $guarantorRegions = ['propinsipj' => ['provinces', 'province'], 'kabupatenpj' => ['regencies', 'regency'],
        'kecamatanpj' => ['districts', 'district'], 'kelurahanpj' => ['villages', 'village']];
    $columns = [
        [
            [['no_rkm_medis', 'No. Rekam Medis']],
            [['nm_pasien', 'Nama Pasien']],
            [['jk', 'Jenis Kelamin', 'select'], ['gol_darah', 'Gol. Darah', 'select']],
            [['tmp_lahir', 'Tempat Lahir'], ['tgl_lahir', 'Tgl. Lahir', 'date']],
            [['pnd', 'Pendidikan', 'select']],
            [['nm_ibu', 'Nama Ibu']],
            [['keluarga', 'Hubungan P.J.', 'select']],
            [['namakeluarga', 'Nama P.J.']],
            [['pekerjaanpj', 'Pekerjaan P.J.']],
            [['suku_bangsa', 'Suku Bangsa', 'select']],
            [['bahasa_pasien', 'Bahasa', 'select']],
            [['cacat_fisik', 'Cacat Fisik', 'select']],
        ],
        [
            [['agama', 'Agama'], ['stts_nikah', 'Status Nikah', 'select']],
            [['kd_pj', 'Jenis Bayar', 'select']],
            [['no_peserta', 'No. Peserta'], ['email', 'Email', 'email']],
            [['no_tlp', 'No. Telp', 'tel'], ['no_ktp', 'No. KTP']],
            [['pekerjaan', 'Pekerjaan']],
            [['alamat', 'Alamat Pasien']],
            [['provinces', 'Provinsi', 'region', 'province'], ['regencies', 'Kab./Kota', 'region', 'regency']],
            [['districts', 'Kecamatan', 'region', 'district'], ['villages', 'Kel./Desa', 'region', 'village']],
            [['alamatpj', 'Alamat P.J.']],
            [['propinsipj', 'Provinsi P.J.'], ['kabupatenpj', 'Kab./Kota P.J.']],
            [['kecamatanpj', 'Kec. P.J.'], ['kelurahanpj', 'Kel./Desa P.J.']],
            [['perusahaan_pasien', 'Instansi', 'select'], ['nip', 'NIP/NRP']],
        ],
    ];
@endphp

<form wire:key="registration-patient-form-{{ $editingPatientNumber ?? 'new' }}" wire:submit="savePatient" novalidate
    class="compact-form flex max-h-[calc(100dvh-8rem)] min-h-0 flex-col">
    <div class="min-h-0 overflow-y-auto overscroll-contain px-1 pb-3">
        <div class="grid items-start gap-3 lg:grid-cols-2 lg:gap-x-6">
            @foreach ($columns as $rows)
                <div class="min-w-0 space-y-1.5">
                    @foreach ($rows as $row)
                        <div class="grid gap-1.5 {{ count($row) === 2 ? 'sm:grid-cols-2' : '' }}">
                            @foreach ($row as $field)
                                @php
                                    [$key, $label] = $field;
                                    $type = $field[2] ?? 'text';
                                    $id = $key === 'nm_pasien' ? 'patient-form-name' : 'patient-form-'.$key;
                                @endphp
                                <div class="grid min-w-0 grid-cols-[6.5rem_minmax(0,1fr)] items-center gap-2">
                                    <label for="{{ $id }}" class="text-compact-table font-[550] text-workspace-secondary dark:text-zinc-200">{{ $label }}</label>
                                    @if ($type === 'region')
                                        @php
                                            $previous = $patientForm[$field[3]] ?? '';
                                            $parentLevel = ['regencies' => 'provinces', 'districts' => 'regencies', 'villages' => 'districts'][$key] ?? null;
                                            $parent = $parentLevel === null ? '' : ($patientRegionIds[$parentLevel] ?? '');
                                        @endphp
                                        <flux:select :id="$id" wire:key="patient-region-{{ $key }}-{{ $parent }}" wire:model.live.change="patientRegionIds.{{ $key }}"
                                            :disabled="!isset($regionOptions[$key])" wire:loading.attr="disabled" wire:target="patientRegionIds">
                                            <flux:select.option value="">{{ filled($previous) && $previous !== '-' && empty($patientRegionIds['provinces']) ? $previous : 'Pilih '.$label }}</flux:select.option>
                                            @foreach ($regionOptions[$key] ?? [] as $option)
                                                <flux:select.option :value="(string) $option['id']">{{ $option['name'] }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    @elseif ($key === 'alamatpj')
                                        <div class="flex min-w-0 items-center gap-2">
                                            @if ($usePatientAddressForGuarantor)
                                                <flux:input :id="$id" readonly x-bind:value="$wire.patientForm.alamat ?? ''" class="min-w-0 flex-1" wire:key="guarantor-address-copy" />
                                            @else
                                                <flux:input :id="$id" wire:model="patientForm.alamatpj" class="min-w-0 flex-1" wire:key="guarantor-address-manual" />
                                            @endif
                                            <label class="flex shrink-0 cursor-pointer items-center gap-1.5 text-compact-table">
                                                <input type="checkbox" wire:model.live="usePatientAddressForGuarantor" class="size-4 cursor-pointer accent-teal-700">
                                                Sama dengan pasien
                                            </label>
                                        </div>
                                    @elseif ($usePatientAddressForGuarantor && isset($guarantorRegions[$key]))
                                        @php
                                            [$level, $source] = $guarantorRegions[$key];
                                            $selected = $patientRegionIds[$level] ?? '';
                                            $name = $selected === '' ? (empty($patientRegionIds['provinces']) ? ($patientForm[$source] ?? '') : '')
                                                : (collect($regionOptions[$level] ?? [])->firstWhere('id', $selected)['name'] ?? '');
                                        @endphp
                                        <flux:input :id="$id" :value="$name" readonly wire:key="guarantor-{{ $key }}-copy" />
                                    @elseif ($type === 'select')
                                        <flux:select :id="$id" wire:model="patientForm.{{ $key }}">
                                            <flux:select.option value="">Pilih {{ $label }}</flux:select.option>
                                            @foreach ($patientOptions[$key] ?? [] as $code => $name)
                                                <flux:select.option :value="(string) $code">{{ filled($name) ? $name : $code }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    @else
                                        <flux:input :id="$id" :type="$type" wire:model="patientForm.{{ $key }}"
                                            :readonly="$key === 'no_rkm_medis' && $editingPatientNumber !== null" />
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>

    <div class="flex shrink-0 justify-end gap-2 border-t border-workspace-line bg-white pt-2 dark:bg-zinc-900">
        @if ($nextRegion !== null && !isset($regionOptions[$nextRegion]))
            <flux:button type="button" size="xs" wire:click="$refresh" class="me-auto enabled:cursor-pointer">Muat wilayah</flux:button>
        @endif
        <flux:button type="button" size="xs" wire:click="cancelPatientForm" class="enabled:cursor-pointer">Batal</flux:button>
        <flux:button type="submit" size="xs" variant="primary" icon="check" class="enabled:cursor-pointer"
            wire:loading.attr="disabled" wire:target="savePatient, patientRegionIds">Simpan</flux:button>
    </div>
</form>
