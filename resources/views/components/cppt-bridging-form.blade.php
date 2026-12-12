@props(['visit', 'visitNumber', 'examDate', 'prefill', 'participant', 'subspecialist', 'provider', 'specialReferralOptions', 'bloodDisorderOptions', 'edit' => null])

<form id="cppt-bridging-save" aria-labelledby="cppt-bridging-modal-heading" class="compact-form cppt-bridging-form space-y-4"
    x-data="{
        editing: @js($edit !== null),
        editingReferral: @js($edit !== null && filled($prefill['referral'] ?? null)),
        visitEnabled: true,
        care: @js($prefill['careCode'] ?? '10'),
        dischargeStatus: null,
        referralEnabled: @js(filled($prefill['referral'] ?? null)),
        referralType: @js($prefill['referral'] ?? ''),
        taccCode: @js($prefill['taccCode'] ?? ''),
        taccReason: @js($prefill['taccReason'] ?? ''),
        registrationDate: @js($prefill['registrationDate'] ?? $visit->tgl_registrasi ?? ''),
        diagnoses: @js(array_intersect_key($prefill['visitFields'], array_flip(['Diagnosa 1', 'Diagnosa 2', 'Diagnosa 3']))),
        get complicationReason() {
            return this.diagnoses['Diagnosa 1'].slice(0, 2).map(value => String(value ?? '').trim()).filter(Boolean).join(' - ');
        },
    }"
    x-on:cppt-discharge-status-selected.window="dischargeStatus = $event.detail.status"
    x-on:cppt-diagnosis-selected.window="diagnoses[$event.detail.slot] = [$event.detail.diagnosis.code, $event.detail.diagnosis.name, $event.detail.diagnosis.nonSpesialis]"
    x-effect="if (!visitEnabled) referralEnabled = false; if (!referralEnabled) referralType = ''"
    x-on:submit.prevent="
        const input = Object.fromEntries(new FormData($el));
        if (editing) {
            $wire.preparePcareBridgingEdit(input, taccCode, taccReason, referralEnabled ? referralType : null);
        } else {
            $wire.savePcareBridging(input, visitEnabled, referralEnabled ? referralType : null, taccCode, taccReason);
        }
    ">
    <fieldset aria-label="Pendaftaran" class="min-w-0 space-y-2">
        <div class="grid grid-cols-[minmax(0,1fr)_7rem] items-center gap-2 sm:grid-cols-[16rem_7rem_minmax(0,18rem)_7rem]">
            <x-cppt-bridging-field label="No. Rawat" class="[&>label]:w-24">
                <flux:input id="pcare-no-rawat" :value="$visitNumber" readonly />
            </x-cppt-bridging-field>
            <flux:input aria-label="No. RM" :value="$visit->no_rkm_medis" readonly />
            <flux:input aria-label="Nama Pasien" :value="$visit->nm_pasien ?? ''" readonly />
            <flux:input id="cppt-pcare-provider" aria-label="Kode Provider" :value="$participant['provider'] ?? ''" readonly />
        </div>
        <div class="grid gap-2 md:grid-cols-3 [&_label]:w-24">
            <x-cppt-bridging-field label="Tgl. Lahir">
                <flux:input id="pcare-tgl-lahir" type="date" :value="$visit->tgl_lahir ?? ''" readonly />
            </x-cppt-bridging-field>
            <x-cppt-bridging-field label="Peserta"><flux:input id="pcare-peserta" :value="$participant['type'] ?? ''" readonly /></x-cppt-bridging-field>
            <x-cppt-bridging-field label="JK">
                <flux:input id="pcare-jk" :value="$participant['gender'] ?? ''" readonly />
            </x-cppt-bridging-field>
            <x-cppt-bridging-field label="No. Kartu"><flux:input id="pcare-no-kartu" :value="$participant['card'] ?? ''" readonly /></x-cppt-bridging-field>
            <x-cppt-bridging-field label="Status"><flux:input id="pcare-status" :value="$participant['status'] ?? ''" readonly /></x-cppt-bridging-field>
            <x-cppt-bridging-field label="No. Kunj."><flux:input id="pcare-no-kunj" :value="$edit['number'] ?? ''" readonly /></x-cppt-bridging-field>
            <x-cppt-bridging-field label="Tgl. Daftar"><flux:input id="pcare-tgl-daftar" name="tglDaftar" type="date" x-model="registrationDate" :value="$prefill['registrationDate'] ?? $visit->tgl_registrasi ?? ''" :readonly="$edit !== null" /></x-cppt-bridging-field>
            <x-cppt-bridging-field label="Jenis Kunjungan">
                <flux:select id="pcare-jenis-kunjungan" name="kunjSakit" :disabled="$edit !== null">
                    <option value="true">Kunjungan Sakit</option>
                    <option value="false">Kunjungan Sehat</option>
                </flux:select>
            </x-cppt-bridging-field>
            <x-cppt-bridging-field label="Perawatan">
                <flux:select id="pcare-perawatan" name="kdTkp" x-model="care" x-on:change="dischargeStatus = null" :disabled="$edit !== null">
                    <option value="10" @selected(($prefill['careCode'] ?? '10') === '10')>10. Rawat Jalan</option>
                    <option value="20" @selected(($prefill['careCode'] ?? '10') === '20')>20. Rawat Inap</option>
                    <option value="50" @selected(($prefill['careCode'] ?? '10') === '50')>50. Promotif Preventif</option>
                </flux:select>
            </x-cppt-bridging-field>
        </div>
        <div class="grid gap-2 md:grid-cols-2 [&_label]:w-24">
            <x-cppt-bridging-field label="Poli Tujuan" picker>
                <flux:input aria-label="Kode Poli" :value="$prefill['poli']->kd_poli_pcare ?? ''" readonly class="w-20! shrink-0" />
                <flux:input id="pcare-poli-tujuan" :value="$prefill['poli']->nm_poli_pcare ?? ''" readonly />
            </x-cppt-bridging-field>
            <x-cppt-bridging-field label="Keluhan"><flux:input id="pcare-keluhan" :value="$prefill['complaint']" readonly /></x-cppt-bridging-field>
        </div>
    </fieldset>

    <fieldset class="min-w-0 space-y-2">
        <legend class="mb-2 text-section-title font-semibold">Pemeriksaan Fisik</legend>
        @php($vitals = [
            ['TB' => 'cm', 'LP' => 'cm', 'BB' => 'kg'],
            ['Sistole' => 'mmHg', 'Diastole' => 'mmHg'],
            ['Respiratory Rate' => '/menit', 'Heart Rate' => 'bpm', 'Suhu' => '°C'],
        ])
        <div class="grid gap-2 lg:grid-cols-3">
            @foreach ($vitals as $group)
                <div @class(['grid content-start gap-1.5', 'grid-cols-[repeat(2,minmax(0,8rem))]' => $loop->first])>
                    @if ($loop->iteration === 2)
                        <span class="text-compact-table font-semibold">Tekanan Darah</span>
                    @endif
                    @foreach ($group as $label => $unit)
                        <x-cppt-bridging-field :label="$label" class="[&>label]:min-w-6">
                            <flux:input :id="'pcare-'.\Illuminate\Support\Str::slug($label)" :name="\Illuminate\Support\Str::slug($label)" :value="$prefill['vitals'][$label]" inputmode="decimal" class="w-14!" />
                            <span class="whitespace-nowrap">{{ $unit }}</span>
                        </x-cppt-bridging-field>
                    @endforeach
                </div>
            @endforeach
        </div>
        <x-cppt-bridging-field label="Anamnesa" class="[&>label]:w-24"><flux:input id="pcare-anamnesa" name="anamnesa" :value="$prefill['anamnesis']" /></x-cppt-bridging-field>
    </fieldset>

    <fieldset class="min-w-0 space-y-2">
        <legend class="sr-only">Kunjungan</legend>
        <label class="inline-flex cursor-pointer items-center gap-2 text-section-title font-semibold">
            <input type="checkbox" x-model="visitEnabled" x-bind:disabled="editing" checked class="size-4 accent-teal-700" /> Kunjungan
        </label>
        <fieldset aria-label="Isian kunjungan" x-bind:disabled="!visitEnabled" class="grid min-w-0 gap-3 disabled:opacity-60 lg:grid-cols-2">
            @foreach ([
                ['Kesadaran', 'Terapi Obat', 'Terapi Non Obat', 'BMHP', 'Alergi Makanan', 'Alergi Udara'],
                ['Tenaga Medis', 'Diagnosa 1', 'Diagnosa 2', 'Diagnosa 3', 'Status Pulang', 'Alergi Obat', 'Prognosa'],
            ] as $group)
                <div class="space-y-1.5">
                    @if ($loop->first)
                        <div class="grid grid-cols-2 gap-2 overflow-x-auto sm:ps-3">
                            <x-cppt-bridging-field label="Tgl. Kunj" picker>
                                <flux:input id="pcare-tgl-kunj" type="date" x-bind:value="registrationDate" readonly class="min-w-0 flex-1" />
                            </x-cppt-bridging-field>
                            <x-cppt-bridging-field label="Tgl Pulang" picker>
                                <flux:input id="pcare-tgl-pulang" name="tglPulang" type="date" :value="$prefill['dischargeDate'] ?? $examDate" class="min-w-0 flex-1" />
                            </x-cppt-bridging-field>
                        </div>
                    @endif
                    @foreach ($group as $label)
                        @php($field = \Illuminate\Support\Str::slug($label))
                        @php($id = 'pcare-'.$field)
                        @php([$code, $name] = $prefill['visitFields'][$label])
                        @php($isDiagnosis = str_starts_with($label, 'Diagnosa '))
                        @php($diagnosisModel = $isDiagnosis ? 'diagnoses['.\Illuminate\Support\Js::from($label)->toHtml().']' : null)
                        <x-cppt-bridging-field :label="$label" :picker="! $isDiagnosis && $label !== 'Status Pulang'" class="[&>label]:w-28">
                            @if ($code !== null)
                                @if ($isDiagnosis)
                                    <flux:input :aria-label="'Kode '.$label" :name="'kode-'.$field" :value="$code" :x-model="$diagnosisModel.'[0]'"
                                        :x-on:input="$diagnosisModel.'[2] = null'" class="w-20! shrink-0" />
                                @elseif ($label === 'Status Pulang')
                                    <flux:input aria-label="Kode Status Pulang" name="kode-status-pulang" :value="$code"
                                        x-bind:value="referralEnabled && !editingReferral ? '4' : (dischargeStatus?.code ?? @js($code))" readonly class="w-20! shrink-0" />
                                @else
                                    <flux:input :aria-label="'Kode '.$label" :name="'kode-'.$field" :value="$code" class="w-20! shrink-0" />
                                @endif
                            @endif
                            @if ($isDiagnosis)
                                <flux:input :id="$id" :name="$field" :value="$name" :x-model="$diagnosisModel.'[1]'"
                                    :x-on:input="$diagnosisModel.'[2] = null'" :x-bind:title="$diagnosisModel.'[1]'" class="min-w-0 flex-1" />
                                <flux:input readonly :aria-label="'Nonspesialis '.$label" title="Nonspesialis"
                                    :x-bind:value="'String('.$diagnosisModel.'[2] ?? \'\')'" class="w-14! shrink-0" />
                                <flux:button type="button" size="xs" icon="paper-clip" variant="ghost"
                                    :aria-label="'Pilih '.$label" :title="'Pilih '.$label"
                                    wire:click="openDiagnosisPicker(@js($label))" class="shrink-0 enabled:cursor-pointer" />
                            @elseif ($label === 'Status Pulang')
                                <flux:input :id="$id" :value="$name" x-bind:value="referralEnabled && !editingReferral ? 'Rujuk Vertikal' : (dischargeStatus?.name ?? @js($code === '4' ? 'Rujuk Vertikal' : $name))" readonly />
                                <flux:button type="button" size="xs" icon="paper-clip" variant="ghost"
                                    aria-label="Pilih Status Pulang" title="Pilih Status Pulang"
                                    x-on:click="$wire.openDischargeStatuses(care)" x-bind:disabled="referralEnabled && !editingReferral"
                                    wire:loading.attr="disabled" wire:target="openDischargeStatuses"
                                    class="shrink-0 enabled:cursor-pointer" />
                            @else
                                <flux:input :id="$id" :name="$field" :value="$name" />
                            @endif
                        </x-cppt-bridging-field>
                    @endforeach
                </div>
            @endforeach
        </fieldset>
    </fieldset>
    <fieldset class="space-y-2 rounded-lg border border-workspace-line p-3 dark:border-zinc-700">
        <legend class="px-1 text-section-title font-semibold">Rujuk Lanjut</legend>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <label class="inline-flex items-center gap-2 text-compact-table has-[:enabled]:cursor-pointer">
                <input type="checkbox" x-model="referralEnabled" x-bind:disabled="editingReferral || !visitEnabled" class="size-4 accent-teal-700" />
                Isi data rujukan
            </label>
            <x-cppt-bridging-field label="Tgl. Est. Rujuk" class="flex-none">
                <flux:input id="pcare-tgl-est-rujuk" type="date" wire:model="referralDate" x-bind:disabled="!referralEnabled" class="w-36!" />
            </x-cppt-bridging-field>
        </div>
        <fieldset aria-label="Isian rujukan" x-bind:disabled="!visitEnabled || !referralEnabled" class="min-w-0 space-y-2 disabled:opacity-60 [&_div>label]:w-32">
            <label class="inline-flex cursor-pointer items-center gap-2 text-xs">
                <input type="radio" name="referralType" value="subspesialis" x-model="referralType" x-bind:disabled="editingReferral" class="size-4 accent-teal-700" />
                Rujukan Subspesialis
            </label>
            <fieldset aria-label="Isian rujukan subspesialis" x-bind:disabled="referralType !== 'subspesialis'" class="grid min-w-0 gap-2 lg:grid-cols-2">
                <x-cppt-bridging-field label="Subspesialis">
                    <flux:input aria-label="Kode Subspesialis" :value="$subspecialist['code'] ?? ''"
                        x-bind:value="$wire.referralSubspecialist?.code ?? ''" readonly class="w-20! shrink-0" />
                    <flux:input id="pcare-subspesialis" :value="$subspecialist['name'] ?? ''"
                        x-bind:value="$wire.referralSubspecialist?.name ?? ''" readonly />
                    <flux:modal.trigger name="cppt-referral-picker">
                        <flux:button type="button" size="xs" icon="paper-clip" variant="ghost" aria-label="Pilih Subspesialis"
                            class="shrink-0 enabled:cursor-pointer" />
                    </flux:modal.trigger>
                </x-cppt-bridging-field>
                @foreach (['PPK Rujukan' => ['referralProvider', 'provider'], 'Sarana' => ['referralFacility', 'facility']] as $label => [$property, $picker])
                    <x-cppt-bridging-field :label="$label">
                        <flux:input :aria-label="'Kode '.$label" x-bind:value="$wire.{{ $property }}?.code ?? ''" readonly class="w-20! shrink-0" />
                        <flux:input :id="'pcare-'.\Illuminate\Support\Str::slug($label)" x-bind:value="$wire.{{ $property }}?.name ?? ''" readonly />
                        <flux:modal.trigger :name="'cppt-referral-'.$picker">
                            <flux:button type="button" size="xs" icon="paper-clip" variant="ghost" :aria-label="'Pilih '.$label"
                                class="shrink-0 enabled:cursor-pointer" />
                        </flux:modal.trigger>
                    </x-cppt-bridging-field>
                @endforeach
                <x-cppt-bridging-field label="Jadwal Faskes">
                    <flux:input id="pcare-jadwal-faskes" name="jadwalFaskes" :value="$provider['schedule'] ?? ''"
                        x-bind:value="$wire.referralProvider?.schedule ?? ''" />
                </x-cppt-bridging-field>
            </fieldset>
            <x-cppt-bridging-field label="TACC">
                <flux:input aria-label="Kode TACC" x-bind:value="taccCode" readonly class="w-20! shrink-0" />
                <flux:input id="pcare-tacc" aria-label="Alasan TACC" x-bind:value="taccCode === '3' ? complicationReason : taccReason" readonly />
                <flux:modal.trigger name="cppt-referral-tacc">
                    <flux:button type="button" size="xs" icon="paper-clip" variant="ghost" aria-label="Pilih TACC"
                        class="shrink-0 enabled:cursor-pointer" />
                </flux:modal.trigger>
            </x-cppt-bridging-field>
            @foreach ([
                'khusus' => ['Rujukan Khusus Layanan Prioritas', 'special', 'specialReferralCode', 'specialReferralProvider', $specialReferralOptions],
                'thalassemia-hemofilia' => ['Rujukan Khusus Thalasemia dan Hemofilia', 'blood-disorder', 'bloodDisorderCode', 'bloodDisorderProvider', $bloodDisorderOptions],
            ] as $type => [$label, $picker, $codeProperty, $providerProperty, $options])
                <label class="inline-flex cursor-pointer items-center gap-2 text-xs">
                    <input type="radio" name="referralType" value="{{ $type }}" x-model="referralType" x-bind:disabled="editingReferral" class="size-4 accent-teal-700" />
                    {{ $label }}
                </label>
                <fieldset aria-label="{{ $label }}" x-bind:disabled="referralType !== @js($type)" class="min-w-0 space-y-2">
                    <x-cppt-bridging-field label="Khusus" :input-id="'pcare-khusus-'.$type">
                        <flux:input aria-label="Kode Khusus" x-bind:value="$wire[@js($codeProperty)]" readonly class="w-20! shrink-0" />
                        <flux:input :id="'pcare-khusus-'.$type" x-bind:value="@js($options)[$wire[@js($codeProperty)]] ?? ''" readonly />
                        <flux:modal.trigger :name="'cppt-referral-'.$picker">
                            <flux:button type="button" size="xs" icon="paper-clip" variant="ghost" :aria-label="'Pilih '.$label"
                                class="shrink-0 enabled:cursor-pointer" />
                        </flux:modal.trigger>
                    </x-cppt-bridging-field>
                    <x-cppt-bridging-field label="PPK Rujukan Khusus" :input-id="'pcare-ppk-rujukan-'.$type">
                        <flux:input aria-label="Kode PPK Rujukan Khusus" x-bind:value="$wire[@js($providerProperty)]?.code ?? ''" readonly class="w-20! shrink-0" />
                        <flux:input :id="'pcare-ppk-rujukan-'.$type" x-bind:value="$wire[@js($providerProperty)]?.name ?? ''" readonly />
                    </x-cppt-bridging-field>
                    <x-cppt-bridging-field label="Catatan" :input-id="'pcare-catatan-'.$type">
                        <flux:textarea :id="'pcare-catatan-'.$type" name="catatan" rows="2">{{ $prefill['referralNote'] ?? '' }}</flux:textarea>
                    </x-cppt-bridging-field>
                </fieldset>
            @endforeach
        </fieldset>
    </fieldset>
    @include('components.rawat-jalan.cppt-tacc-picker')
</form>
