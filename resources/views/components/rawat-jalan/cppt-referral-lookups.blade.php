@foreach ([
    'facility' => ['Pilih Sarana PCare', $referralFacilities, 'chooseReferralFacility', 'loadReferralFacilities', 'referralFacility'],
    'discharge' => ['Pilih Status Pulang PCare', $dischargeStatuses, 'chooseDischargeStatus', 'openDischargeStatuses', 'dischargeStatus'],
    'provider' => ['Pilih PPK Rujukan PCare', $referralProviders, 'chooseReferralProvider', 'loadReferralProviders', 'referralProvider'],
    'special' => ['Pilih Rujukan Khusus Layanan Prioritas', $specialReferralProviders, 'chooseSpecialReferralProvider', 'loadSpecialReferralProviders', 'specialReferralProvider'],
    'blood-disorder' => ['Pilih Rujukan Khusus Thalasemia dan Hemofilia', $bloodDisorderProviders, 'chooseSpecialReferralProvider', 'loadSpecialReferralProviders', 'bloodDisorderProvider'],
] as $picker => [$title, $rows, $choose, $load, $error])
    @php($simplePicker = in_array($picker, ['facility', 'discharge'], true))
    <flux:modal :name="'cppt-referral-'.$picker" :aria-labelledby="'cppt-referral-'.$picker.'-heading'"
        :class="$simplePicker ? 'w-full max-w-lg' : 'w-full max-w-5xl!'">
        <div class="compact-form space-y-3" x-data="{ query: '', loading: false }">
            <flux:heading :id="'cppt-referral-'.$picker.'-heading'">{{ $title }}</flux:heading>
            @if ($picker === 'provider')
                <form wire:submit="loadReferralProviders"
                    class="grid gap-x-4 gap-y-2 text-compact-table sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-center">
                    <dl class="grid gap-2 sm:col-span-2 sm:grid-cols-2 lg:col-span-2">
                        <div class="flex flex-wrap items-baseline gap-x-2">
                            <dt class="font-semibold">Subspesialis</dt>
                            <dd>{{ $referralSubspecialist ? $referralSubspecialist['code'].' · '.$referralSubspecialist['name'] : 'Belum dipilih' }}</dd>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-x-2">
                            <dt class="font-semibold">Sarana</dt>
                            <dd>{{ $referralFacility ? $referralFacility['code'].' · '.$referralFacility['name'] : 'Belum dipilih' }}</dd>
                        </div>
                    </dl>
                    <div class="flex flex-wrap items-center gap-2">
                        <label for="cppt-ppk-date" class="font-semibold">Tgl. Est. Rujuk</label>
                        <flux:input id="cppt-ppk-date" type="date" wire:model.live="referralDate" class="w-36! [&_input]:text-compact-table!" />
                        <flux:button type="submit" size="xs" icon="check" aria-label="Cari PPK rujukan" title="Cari PPK rujukan"
                            class="text-emerald-700! dark:text-emerald-300! enabled:cursor-pointer" />
                    </div>
                    <flux:error name="referralDate" class="sm:col-span-2 lg:col-span-3" />
                </form>
            @elseif (in_array($picker, ['special', 'blood-disorder'], true))
                @php($isBloodDisorder = $picker === 'blood-disorder')
                <div class="space-y-2">
                    <form wire:submit="{{ $isBloodDisorder ? 'loadSpecialReferralProviders(true)' : 'loadSpecialReferralProviders' }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 text-compact-table">
                        <label for="cppt-{{ $picker }}-code" class="font-semibold">Khusus</label>
                        <flux:select :id="'cppt-'.$picker.'-code'" wire:model.live="{{ $isBloodDisorder ? 'bloodDisorderCode' : 'specialReferralCode' }}" class="w-56!">
                            <option value="">Pilih kode khusus</option>
                            @foreach (($isBloodDisorder ? $this->bloodDisorderOptions : $this->specialReferralOptions) as $code => $name)
                                <option wire:key="{{ $picker }}-referral-{{ $code }}" value="{{ $code }}">{{ $name }} {{ $code }}</option>
                            @endforeach
                        </flux:select>
                        @if ($isBloodDisorder)
                            <label for="cppt-blood-disorder-subspesialis" class="font-semibold">Subspesialis</label>
                            <flux:select id="cppt-blood-disorder-subspesialis" wire:model.live="bloodDisorderSubspecialist" class="w-56!">
                                <option value="">Pilih subspesialis</option>
                                @foreach ($this->bloodDisorderSubspecialistOptions as $code => $name)
                                    <option wire:key="blood-disorder-subspesialis-{{ $code }}" value="{{ $code }}">{{ $name }} {{ $code }}</option>
                                @endforeach
                            </flux:select>
                        @endif
                        <label for="cppt-{{ $picker }}-date" class="font-semibold">Tgl. Est. Rujuk</label>
                        <flux:input :id="'cppt-'.$picker.'-date'" type="date" wire:model.live="referralDate" class="w-36! [&_input]:text-compact-table!" />
                        <flux:button type="submit" size="xs" icon="check" aria-label="Cari PPK rujukan khusus" title="Cari PPK rujukan khusus"
                            class="text-emerald-700! dark:text-emerald-300! enabled:cursor-pointer" />
                    </form>
                    <flux:error name="referralDate" />
                </div>
            @elseif ($picker === 'facility')
                <flux:input type="search" x-model="query" autofocus aria-label="Cari sarana" placeholder="Cari kode atau nama sarana"
                    x-on:input.debounce.1500ms="
                        if (!$el.closest('dialog')?.open || !query.trim() || loading || $wire.referralFacilities !== null) return;
                        loading = true;
                        try { await $wire.loadReferralFacilities(); } finally { loading = false; }
                    " />
            @else
                <flux:input type="search" x-model="query" autofocus aria-label="Cari status pulang" placeholder="Cari kode atau nama status pulang" />
            @endif

            <flux:error :name="$error" />
            <p wire:loading wire:target="{{ $load }}" role="status" class="text-compact-table">Memuat referensi PCare…</p>

            @if ($rows === [])
                <p role="status" class="text-compact-table">Tidak ada hasil dari PCare.</p>
            @elseif ($rows !== null)
                @php($terms = array_map(fn (array $row) => mb_strtolower($row['code'].' '.$row['name']), $rows))
                @unless ($simplePicker)
                    <div aria-hidden="true" class="hidden grid-cols-[5rem_minmax(0,1.1fr)_3rem_minmax(0,.75fr)_minmax(0,1.6fr)] gap-3 px-3 py-1 text-compact-table font-semibold md:grid">
                        <span>Kode</span><span>PPK Rujukan</span><span>Kelas</span><span>Cabang</span><span>Jadwal</span>
                    </div>
                @endunless
                <ul aria-label="Hasil pencarian" wire:loading.remove wire:target="{{ $load }}"
                    class="max-h-[45dvh] divide-y divide-workspace-line overflow-auto rounded-md border border-workspace-line dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach ($rows as $index => $row)
                        <li wire:key="referral-{{ $picker }}-{{ $index }}"
                            x-show="@js($terms[$index]).includes(query.trim().toLowerCase())">
                            <button type="button" wire:click="{{ $choose }}({{ $index }}{{ $picker === 'blood-disorder' ? ', true' : '' }})"
                                wire:loading.attr="disabled" wire:target="{{ $choose }}"
                                @class([
                                    'w-full gap-3 px-3 py-1.5 text-left text-compact-table enabled:cursor-pointer hover:bg-teal-50 focus-visible:outline focus-visible:-outline-offset-2 focus-visible:outline-teal-700 dark:hover:bg-teal-950',
                                    'grid grid-cols-[5rem_minmax(0,1fr)] items-start md:grid-cols-[5rem_minmax(0,1.1fr)_3rem_minmax(0,.75fr)_minmax(0,1.6fr)]' => ! $simplePicker,
                                    'flex items-center' => $simplePicker,
                                ])>
                                <span class="w-20 shrink-0 font-semibold">{{ $row['code'] }}</span>
                                <span>{{ $row['name'] }}</span>
                                @unless ($simplePicker)
                                    <span><span class="font-semibold md:sr-only">Kelas </span>{{ $row['class'] ?: '—' }}</span>
                                    <span><span class="font-semibold md:sr-only">Cabang </span>{{ $row['branch'] ?: '—' }}</span>
                                    <span class="col-span-2 whitespace-pre-line md:col-span-1"><span class="font-semibold md:sr-only">Jadwal </span>{{ $row['schedule'] ?: '—' }}</span>
                                @endunless
                            </button>
                        </li>
                    @endforeach
                    <li x-cloak x-show="!@js($terms).some(term => term.includes(query.trim().toLowerCase()))"
                        class="px-3 py-2 text-compact-table">Hasil pencarian tidak ditemukan.</li>
                </ul>
            @endif
        </div>
    </flux:modal>
@endforeach
