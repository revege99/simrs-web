<flux:table class="compact-table striped-table table-auto! whitespace-nowrap [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5">
    <flux:table.columns>
        @foreach (['Tanggal', 'Jenis', 'Perawatan', 'No. Kunjungan', 'No. Rawat', 'Masa Aktif Rujukan', 'Faskes Rujukan', 'Tanggal Rujukan', 'Poli', 'Dokter', 'Keluhan', 'Status Pengiriman', 'Spesialisasi', 'TACC', 'Alasan TACC', 'Catatan Rujukan'] as $label)
            <flux:table.column>{{ $label }}</flux:table.column>
        @endforeach
        @if ($withActions)
            <flux:table.column align="end" sticky>Aksi</flux:table.column>
        @endif
    </flux:table.columns>
    <flux:table.rows>
        @forelse ($history as $record)
            <flux:table.row wire:key="pcare-{{ $record->record_type }}-{{ $record->no_rawat }}">
                <flux:table.cell>{{ $record->tglDaftar }}</flux:table.cell>
                <flux:table.cell><span class="font-semibold">{{ $record->type_label }}</span></flux:table.cell>
                <flux:table.cell>{{ $record->care_type ?: '—' }}</flux:table.cell>
                <flux:table.cell>{{ $record->noKunjungan ?: '?' }}</flux:table.cell>
                <flux:table.cell>{{ $record->no_rawat }}</flux:table.cell>
                <flux:table.cell>
                    @isset($record->referral_expiry)
                        <span @class([
                            'inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 font-medium',
                            'bg-teal-50 text-teal-800 dark:bg-teal-950 dark:text-teal-200' => $record->referral_active,
                            'bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-200' => ! $record->referral_active,
                        ])>
                            <flux:icon.clock aria-hidden="true" class="size-3.5" />
                            {{ $record->referral_status }} ? Batas {{ $record->referral_expiry }}
                        </span>
                    @else
                        ?
                    @endisset
                </flux:table.cell>
                @foreach (['facility', 'referral_date', 'nmPoli', 'doctor', 'complaint', 'sent_status', 'specialty', 'tacc', 'tacc_reason', 'referral_note'] as $column)
                    <flux:table.cell>
                        <span class="block max-w-60 truncate" title="{{ $record->{$column} }}">{{ $record->{$column} ?: '?' }}</span>
                    </flux:table.cell>
                @endforeach
                @if ($withActions)
                <flux:table.cell align="end" sticky class="bg-white dark:bg-zinc-900">
                        @if (filled($record->noKunjungan) && ($this->canSavePcareBridging || $record->record_type === 'subspesialis'))
                            <flux:dropdown position="bottom" align="end">
                                <flux:button type="button" size="xs" variant="ghost" icon="ellipsis-horizontal"
                                    :aria-label="'Aksi kunjungan '.$record->noKunjungan" class="size-6! enabled:cursor-pointer" />
                                <flux:menu>
                                    @if ($this->canSavePcareBridging)
                                        <flux:menu.item icon="pencil-square" wire:click="openBridgingEdit(@js($record->record_type), @js($record->no_rawat))"
                                            class="cursor-pointer">Ganti</flux:menu.item>
                                    @endif
                                    @if ($record->record_type === 'subspesialis')
                                        <flux:menu.item icon="printer" target="_blank" rel="noopener noreferrer"
                                            :href="route('rawat-jalan.cppt.referral', ['visit' => $record->no_rawat])"
                                            :aria-label="'Cetak rujukan '.$record->noKunjungan" class="cursor-pointer">Cetak</flux:menu.item>
                                    @endif
                                </flux:menu>
                            </flux:dropdown>
                        @else
                            ?
                        @endif
                    </flux:table.cell>
            @endif
            </flux:table.row>
        @empty
            <flux:table.row><flux:table.cell :colspan="$withActions ? 17 : 16">Belum ada riwayat PCare untuk pasien ini.</flux:table.cell></flux:table.row>
        @endforelse
    </flux:table.rows>
</flux:table>
