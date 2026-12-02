@props(['options', 'label'])

<form wire:submit="applyVisitFilters" aria-label="{{ $label }}" class="compact-form flex flex-wrap items-start gap-2">
    <div class="w-44 max-w-full">
        <flux:input type="search" label="Pencarian" placeholder="Nama pasien atau nomor" wire:model.live.debounce.300ms="filterSearch" x-on:keydown.enter="if (! $event.isComposing) $event.preventDefault()" maxlength="75" />
    </div>
    <div class="w-[8.25rem] max-w-full">
        <flux:input type="date" label="Tanggal awal" wire:model="filterStartDate" required />
    </div>
    <div class="w-[8.25rem] max-w-full">
        <flux:input type="date" label="Tanggal akhir" wire:model="filterEndDate" required />
    </div>
    <div class="w-36 max-w-full">
        @if (config('simrs.khanza_auth.enabled') && auth()->user()->khanza_doctor_code !== null)
            <flux:input label="Dokter" :value="auth()->user()->name" readonly />
        @else
            <flux:select label="Dokter" wire:model="filterDoctorCode">
                <flux:select.option value="">Semua dokter</flux:select.option>
                @foreach ($options['doctors'] ?? [] as $code => $name)
                    <flux:select.option :value="$code" wire:key="visit-filter-doctor-{{ $code }}">{{ $name }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>
    <div class="w-36 max-w-full">
        <flux:select label="Poli" wire:model="filterClinicCode">
            <flux:select.option value="">Semua poli</flux:select.option>
            @foreach ($options['clinics'] ?? [] as $code => $name)
                <flux:select.option :value="$code" wire:key="visit-filter-clinic-{{ $code }}">{{ $name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>
    <flux:button type="submit" size="sm" icon="magnifying-glass" class="mt-[19px] h-[30px]! text-xs!">Cari</flux:button>
</form>
