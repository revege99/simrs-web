@props(['options', 'label', 'payers' => null])

<form wire:submit="applyVisitFilters" aria-label="{{ $label }}" class="compact-form flex flex-wrap items-center gap-2" novalidate>
    <div class="w-44 max-w-full">
        <flux:input type="search" aria-label="Pencarian" placeholder="Nama pasien atau nomor" wire:model.live.debounce.300ms="filterSearch" x-on:keydown.enter="if (! $event.isComposing) $event.preventDefault()" maxlength="75" />
    </div>
    <div role="group" aria-labelledby="visit-filter-period" class="flex max-w-full items-center gap-1.5">
        <span id="visit-filter-period" class="shrink-0 text-compact-table font-[550]">Tgl.</span>
        <flux:input type="date" aria-label="Tanggal awal" wire:model="filterStartDate" class="w-[8.25rem]! min-w-0" required />
        <span aria-hidden="true">-</span>
        <flux:input type="date" aria-label="Tanggal akhir" wire:model="filterEndDate" class="w-[8.25rem]! min-w-0" required />
    </div>
    <div class="flex items-center gap-2">
        <label for="visit-filter-doctor" class="text-compact-table font-[550]">Dokter</label>
        @if (config('simrs.khanza_auth.enabled') && auth()->user()->khanza_doctor_code !== null)
            <flux:input id="visit-filter-doctor" :value="auth()->user()->name" class="w-36!" readonly />
        @else
            <flux:select id="visit-filter-doctor" wire:model="filterDoctorCode" class="w-36!">
                <flux:select.option value="">Semua dokter</flux:select.option>
                @foreach ($options['doctors'] ?? [] as $code => $name)
                    <flux:select.option :value="$code" wire:key="visit-filter-doctor-{{ $code }}">{{ $name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>
    <div class="flex items-center gap-2">
        <label for="visit-filter-clinic" class="text-compact-table font-[550]">Poli</label>
        <flux:select id="visit-filter-clinic" wire:model="filterClinicCode" class="w-36!">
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
    <flux:button type="submit" size="xs" icon="check" aria-label="Cari" title="Cari" class="size-[30px]! enabled:cursor-pointer" />
</form>
