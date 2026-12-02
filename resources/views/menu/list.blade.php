@if ($menu !== 'obat-alkes-bhp')
<div class="compact-form flex flex-wrap items-end gap-2 p-3">
    <flux:input type="search" placeholder="Cari data" aria-label="Cari data" wire:model.live.debounce.300ms="search" maxlength="100" class="w-full sm:w-64!" />
    @if (in_array($menu, ['rekap-obat', 'rekap-pasien'], true))
        <flux:input type="date" aria-label="Tanggal laporan" wire:model.live.change="date" class="w-36!" />
    @endif
</div>
@else
    <flux:error name="selectedMedicine" class="px-3" />
@endif
@php($rows = $this->rows)
@if ($rows === null)
    <p class="px-3 pb-3 text-xs text-workspace-secondary dark:text-zinc-300" role="status">Data Khanza sementara tidak dapat dimuat.</p>
@else
    @php($columns = $this->columns)
    <flux:table :paginate="$menu === 'obat-alkes-bhp' ? null : $rows" :aria-labelledby="$titleId" :class="'compact-table striped-table table-auto!'.($menu === 'obat-alkes-bhp' ? ' [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5' : '')" :container:class="$menu === 'obat-alkes-bhp' ? 'visit-table-container' : null">
        <flux:table.columns sticky>
            @foreach ($columns as $label)
                <flux:table.column>{{ $label }}</flux:table.column>
            @endforeach
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($rows as $row)
                <flux:table.row :wire:key="$menu === 'obat-alkes-bhp' ? 'medicine-'.$row->kode_brng : null"
                    :wire:click="$menu === 'obat-alkes-bhp' ? 'selectMedicine('.\Illuminate\Support\Js::from($row->kode_brng).')' : null"
                    :class="$menu === 'obat-alkes-bhp' ? 'cursor-pointer hover:bg-teal-50! focus-within:bg-teal-50! dark:hover:bg-teal-950! dark:focus-within:bg-teal-950!' : null">
                    @foreach ($columns as $column => $label)
                        <flux:table.cell>
                            @if ($menu === 'obat-alkes-bhp' && $column === 'nama_brng')
                                <button type="button" aria-label="Pilih {{ $row->nama_brng ?? $row->kode_brng }}"
                                    class="cursor-pointer rounded text-start font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600">
                                    {{ $row->nama_brng ?? $row->kode_brng }}
                                </button>
                            @else
                                {{ match ($row->{$column}) {
                                'true' => 'Ya',
                                'false' => 'Tidak',
                                null, '' => '—',
                                default => $row->{$column},
                                } }}
                            @endif
                        </flux:table.cell>
                    @endforeach
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell :colspan="count($columns)">Tidak ada data yang sesuai.</flux:table.cell></flux:table.row>
            @endforelse
            @if ($menu === 'obat-alkes-bhp' && $rows->hasMorePages())
                <tr wire:key="medicine-more-{{ $medicineLimit }}-{{ md5($search) }}" wire:intersect.once="loadMoreMedicines" aria-hidden="true">
                    <td colspan="{{ count($columns) }}" class="h-px p-0"></td>
                </tr>
            @endif
        </flux:table.rows>
    </flux:table>
@endif
