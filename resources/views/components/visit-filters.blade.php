@props(['options', 'label', 'payers' => null, 'mobileLayout' => false])

<form wire:submit="applyVisitFilters" aria-label="{{ $label }}"
    @class(['compact-form gap-2', 'grid w-full grid-cols-2 sm:flex sm:w-auto sm:flex-wrap sm:items-center' => $mobileLayout, 'flex flex-wrap items-center' => ! $mobileLayout]) novalidate>
    <div @class(['max-w-full', 'col-span-2 min-w-0 sm:w-44' => $mobileLayout, 'w-44' => ! $mobileLayout])>
        <flux:input type="search" aria-label="Pencarian" placeholder="Nama pasien atau nomor" wire:model.live.debounce.300ms="filterSearch" x-on:keydown.enter="if (! $event.isComposing) $event.preventDefault()" maxlength="75" />
    </div>
    <div role="group" aria-labelledby="visit-filter-period"
        @class(['max-w-full gap-1.5', 'col-span-2 grid min-w-0 grid-cols-2 sm:flex sm:items-center' => $mobileLayout, 'flex items-center' => ! $mobileLayout])>
        <span id="visit-filter-period" class="col-span-2 shrink-0 text-compact-table font-[550]">
            @if ($mobileLayout)
                <span class="sm:hidden">Rentang tanggal</span>
                <span class="hidden sm:inline">Tgl.</span>
            @else
                Tgl.
            @endif
        </span>
        <flux:input type="date" aria-label="Tanggal awal" wire:model="filterStartDate"
            :class="$mobileLayout ? 'w-full! min-w-0 sm:w-[8.25rem]!' : 'w-[8.25rem]! min-w-0'" required />
        <span aria-hidden="true" @class(['hidden sm:inline' => $mobileLayout])>-</span>
        <flux:input type="date" aria-label="Tanggal akhir" wire:model="filterEndDate"
            :class="$mobileLayout ? 'w-full! min-w-0 sm:w-[8.25rem]!' : 'w-[8.25rem]! min-w-0'" required />
    </div>
    <div @class(['flex', 'min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2' => $mobileLayout, 'items-center gap-2' => ! $mobileLayout])>
        <label for="visit-filter-doctor" class="text-compact-table font-[550]">Dokter</label>
        @if (config('simrs.khanza_auth.enabled') && auth()->user()->khanza_doctor_code !== null)
            <flux:input id="visit-filter-doctor" :value="auth()->user()->name" :class="$mobileLayout ? 'w-full! min-w-0 sm:w-36!' : 'w-36!'" readonly />
        @else
            <flux:select id="visit-filter-doctor" wire:model="filterDoctorCode" :class="$mobileLayout ? 'w-full! min-w-0 sm:w-36!' : 'w-36!'">
                <flux:select.option value="">Semua dokter</flux:select.option>
                @foreach ($options['doctors'] ?? [] as $code => $name)
                    <flux:select.option :value="$code" wire:key="visit-filter-doctor-{{ $code }}">{{ $name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>
    <div @class(['flex', 'min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2' => $mobileLayout, 'items-center gap-2' => ! $mobileLayout])>
        <label for="visit-filter-clinic" class="text-compact-table font-[550]">Poli</label>
        <flux:select id="visit-filter-clinic" wire:model="filterClinicCode" :class="$mobileLayout ? 'w-full! min-w-0 sm:w-36!' : 'w-36!'">
            <flux:select.option value="">Semua poli</flux:select.option>
            @foreach ($options['clinics'] ?? [] as $code => $name)
                <flux:select.option :value="$code" wire:key="visit-filter-clinic-{{ $code }}">{{ $name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>
    @if ($payers !== null)
        <div class="flex items-center gap-2">
            <label for="visit-filter-payer" class="text-compact-table font-[550]">Penjab</label>
            <flux:select id="visit-filter-payer" wire:model="filterPayerCode" class="w-36!">
                <flux:select.option value="">Semua penjab</flux:select.option>
                @foreach ($payers as $code => $name)
                    <flux:select.option :value="$code" wire:key="visit-filter-payer-{{ $code }}">{{ $name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    @endif
    @if ($mobileLayout)
        <flux:button type="submit" size="xs" icon="check" aria-label="Cari" title="Cari"
            class="col-span-2 h-10! w-full enabled:cursor-pointer sm:size-[30px]!">
            <span class="sm:hidden">Cari</span>
        </flux:button>
    @else
        <flux:button type="submit" size="xs" icon="check" aria-label="Cari" title="Cari" class="size-[30px]! enabled:cursor-pointer" />
    @endif
</form>
