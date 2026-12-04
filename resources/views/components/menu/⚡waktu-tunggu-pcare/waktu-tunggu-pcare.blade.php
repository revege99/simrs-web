
<section aria-label="Waktu Tunggu PCare" class="visit-list-panel"
    x-data="{
        waitTime(taken, called) {
            if (!taken || !called) return '—';
            const asDate = value => Date.parse(value.replace(' ', 'T') + '+07:00');
            const seconds = Math.floor((asDate(called) - asDate(taken)) / 1000);
            if (!Number.isFinite(seconds) || seconds < 0) return '—';
            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor((seconds % 3600) / 60);
            return [hours ? hours + ' jam' : '', minutes ? minutes + ' menit' : '', seconds % 60 + ' detik'].filter(Boolean).join(' ');
        },
    }">
    <div class="visit-list-toolbar">
        <x-visit-filters :options="$this->visitFilterOptions" label="Filter waktu tunggu PCare" />
    </div>

    @php($visits = $this->visits)
    @if ($visits === null)
        <flux:text role="status" class="p-3">Data waktu tunggu PCare sementara tidak dapat dimuat.</flux:text>
    @else
        <flux:table aria-label="Daftar waktu tunggu PCare"
            class="compact-table striped-table table-auto! whitespace-nowrap [&_[data-flux-column]]:py-1 [&_[data-flux-cell]]:h-7 [&_[data-flux-cell]]:py-0.5"
            container:class="visit-table-container">
            <flux:table.columns sticky>
                <flux:table.column>No. Registrasi</flux:table.column>
                <flux:table.column>No. Rekam Medis</flux:table.column>
                <flux:table.column>Nama Pasien</flux:table.column>
                <flux:table.column>No. Rawat</flux:table.column>
                <flux:table.column>Tgl. Reg</flux:table.column>
                <flux:table.column>Jam Ambil Antrean</flux:table.column>
                <flux:table.column>Jam Panggil</flux:table.column>
                <flux:table.column>Status Panggilan</flux:table.column>
                <flux:table.column>Waktu Payload (ms)</flux:table.column>
                <flux:table.column>Waktu Tunggu</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($visits as $visit)
                    @php($called = $visit->waktu_hadir ?? $visit->waktu_tidak_hadir)
                    <flux:table.row wire:key="pcare-wait-{{ $visit->no_rawat }}">
                        <flux:table.cell>{{ $visit->no_reg }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->no_rkm_medis }}</flux:table.cell>
                        <flux:table.cell><span class="font-[550] text-workspace-heading dark:text-slate-200">{{ $visit->nm_pasien ?? '—' }}</span></flux:table.cell>
                        <flux:table.cell>{{ $visit->no_rawat }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->tgl_registrasi }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->taken_at ? substr($visit->taken_at, 11, 8) : '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $called ? substr($called, 11, 8) : '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->waktu_hadir ? 'Hadir' : ($visit->waktu_tidak_hadir ? 'Tidak Hadir' : '—') }}</flux:table.cell>
                        <flux:table.cell>{{ $visit->waktu_payload ?? '—' }}</flux:table.cell>
                        <flux:table.cell><span x-text="waitTime(@js($visit->taken_at), @js($called))">—</span></flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="10" class="py-5">Tidak ada kunjungan yang sesuai dengan filter.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @endif
</section>
