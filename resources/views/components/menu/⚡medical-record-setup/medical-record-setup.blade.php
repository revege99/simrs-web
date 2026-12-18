
<div class="max-w-xl">
    <flux:card class="space-y-4">
        <flux:heading level="1" size="lg">Setup Rekam Medis</flux:heading>
        @if ($this->numbers === null)
            <p role="status" class="text-xs">Nomor acuan RM di Khanza belum dapat dimuat.</p>
        @else
            @if ($this->numbers->count() <= 1)
                <form wire:submit="save" class="compact-form space-y-3">
                    <flux:input label="Nomor acuan RM" wire:model="number" maxlength="15" autocomplete="off" description="Nomor berikutnya dihitung dari nilai ini." />
                    <flux:button type="submit" size="sm" variant="primary" icon="check" class="enabled:cursor-pointer">
                        {{ $originalNumber === null ? 'Simpan' : 'Ubah' }}
                    </flux:button>
                </form>
            @else
                <p role="status" class="text-xs">Khanza memiliki lebih dari satu baris nomor acuan. Hapus entri berlebih agar pengaturan dapat diubah.</p>
            @endif
            @if ($this->numbers->isNotEmpty())
                <flux:table aria-label="Nomor acuan RM tersimpan" class="compact-table">
                    <flux:table.columns>
                        <flux:table.column>Nomor tersimpan</flux:table.column>
                        <flux:table.column align="end">Aksi</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->numbers->uniqueStrict() as $savedNumber)
                            <flux:table.row wire:key="rm-counter-{{ $savedNumber }}">
                                <flux:table.cell>{{ $savedNumber }}</flux:table.cell>
                                <flux:table.cell align="end">
                                    <flux:button type="button" size="xs" icon="trash" variant="danger" class="enabled:cursor-pointer"
                                        wire:click="confirmDeletion(@js($savedNumber))">Hapus</flux:button>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        @endif
    </flux:card>
    <flux:modal name="delete-medical-record-counter" wire:close="cancelDeletion" :closable="false" class="w-full max-w-sm">
        @if ($numberToDelete !== null)
            <x-action-confirmation heading-id="delete-medical-record-counter-title" heading="Hapus nomor acuan RM"
                confirm-label="Ya, hapus" confirm-action="delete" :danger="true"
                note="Pembuatan nomor RM membutuhkan tepat satu nomor acuan. Isi kembali lewat Setup Rekam Medis jika tabel kosong.">
                Hapus entri dengan nomor acuan <strong>{{ $numberToDelete }}</strong>?
            </x-action-confirmation>
        @endif
    </flux:modal>
</div>
