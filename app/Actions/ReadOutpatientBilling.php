<?php

namespace App\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReadOutpatientBilling
{
    private const OPERATION_COSTS = [
        'biayaoperator1', 'biayaoperator2', 'biayaoperator3', 'biayaasisten_operator1', 'biayaasisten_operator2',
        'biayaasisten_operator3', 'biayainstrumen', 'biayadokter_anak', 'biayaperawaat_resusitas', 'biayadokter_anestesi',
        'biayaasisten_anestesi', 'biayaasisten_anestesi2', 'biayabidan', 'biayabidan2', 'biayabidan3', 'biayaperawat_luar',
        'biayaalat', 'biayasewaok', 'akomodasi', 'bagian_rs', 'biaya_omloop', 'biaya_omloop2', 'biaya_omloop3',
        'biaya_omloop4', 'biaya_omloop5', 'biayasarpras', 'biaya_dokter_pjanak', 'biaya_dokter_umum',
    ];

    public function visit(string $number, ?string $doctor): ?object
    {
        return $this->table('reg_periksa as visit')
            ->leftJoin('pasien as patient', 'patient.no_rkm_medis', '=', 'visit.no_rkm_medis')
            ->leftJoin('dokter as doctor', 'doctor.kd_dokter', '=', 'visit.kd_dokter')
            ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'visit.kd_poli')
            ->leftJoin('penjab as payer', 'payer.kd_pj', '=', 'visit.kd_pj')
            ->where('visit.no_rawat', $number)->where('visit.status_lanjut', 'Ralan')
            ->when($doctor !== null, fn (Builder $query): Builder => $query->where('visit.kd_dokter', $doctor))
            ->first(['visit.no_rawat', 'visit.no_rkm_medis', 'visit.tgl_registrasi', 'visit.jam_reg', 'visit.biaya_reg',
                'visit.status_bayar', 'visit.stts', 'patient.nm_pasien', 'doctor.nm_dokter', 'clinic.nm_poli', 'payer.png_jawab']);
    }

    public function charges(object $visit): array
    {
        $saved = $this->table('billing')->where('no_rawat', $visit->no_rawat)->orderBy('noindex')
            ->get(['no', 'nm_perawatan', 'biaya', 'jumlah', 'tambahan', 'totalbiaya', 'status']);
        if ($saved->isNotEmpty()) {
            $rows = $saved->reject(fn (object $row): bool => in_array($row->status, ['-', 'Dokter', 'TtlObat'], true)
                || (blank(trim((string) $row->nm_perawatan)) && (float) $row->totalbiaya === 0.0))
                ->map(fn (object $row): array => $this->line($row->status, trim($row->nm_perawatan), (float) $row->biaya,
                    (float) $row->jumlah, (float) $row->tambahan, (float) $row->totalbiaya));
        } else {
            $rows = $this->draft($visit);
        }

        return ['saved' => $saved->isNotEmpty(), 'rows' => $rows, 'total' => $rows->sum('total')];
    }

    private function draft(object $visit): Collection
    {
        $number = $visit->no_rawat;
        $rows = collect([$this->line('Registrasi', 'Biaya registrasi', (float) $visit->biaya_reg)]);
        $adjustments = $this->table('temporary_tambahan_potongan')->where('no_rawat', $number)->get()->groupBy('status');
        foreach ([
            ['rawat_jl_dr', 'jns_perawatan', 'biaya_rawat', 'Ralan Dokter'],
            ['rawat_jl_drpr', 'jns_perawatan', 'biaya_rawat', 'Ralan Dokter Paramedis'],
            ['rawat_jl_pr', 'jns_perawatan', 'biaya_rawat', 'Ralan Paramedis'],
            ['periksa_lab', 'jns_perawatan_lab', 'biaya', 'Laborat'],
            ['periksa_radiologi', 'jns_perawatan_radiologi', 'biaya', 'Radiologi'],
        ] as [$table, $master, $cost, $category]) {
            $lab = $category === 'Laborat'
                ? $this->table('detail_periksa_lab')->where('no_rawat', $number)->groupBy('kd_jenis_prw')
                    ->selectRaw('kd_jenis_prw, SUM(biaya_item) AS total')->pluck('total', 'kd_jenis_prw')
                : collect();
            $items = $this->table($table.' as item')->join($master.' as service', 'service.kd_jenis_prw', '=', 'item.kd_jenis_prw')
                ->where('item.no_rawat', $number)->groupBy('service.kd_jenis_prw', 'service.nm_perawatan')
                ->orderBy('service.nm_perawatan')->selectRaw("service.kd_jenis_prw, service.nm_perawatan, COUNT(*) AS qty, SUM(item.$cost) AS total")->get();
            foreach ($items as $item) {
                $extra = $category === 'Laborat' ? (float) ($lab[$item->kd_jenis_prw] ?? 0)
                    : (float) ($adjustments->get($category)?->firstWhere('nama_tambahan', $item->nm_perawatan)?->biaya ?? 0);
                $rows->push($this->line($category, $item->nm_perawatan, $item->total / $item->qty, (float) $item->qty, $extra));
            }
        }

        $costs = implode(' + ', array_map(fn (string $column): string => "COALESCE(item.$column, 0)", self::OPERATION_COSTS));
        foreach ($this->table('operasi as item')->join('paket_operasi as package', 'package.kode_paket', '=', 'item.kode_paket')
            ->where('item.no_rawat', $number)->selectRaw("package.nm_perawatan, $costs AS biaya")->get() as $operation) {
            $rows->push($this->line('Operasi', $operation->nm_perawatan, (float) $operation->biaya));
        }

        $direct = $this->table('tagihan_obat_langsung')->where('no_rawat', $number)->value('besar_tagihan');
        if ($direct !== null) {
            $rows->push($this->line('Obat', 'Obat & BHP', (float) $direct));
        }
        foreach ($this->table('beri_obat_operasi as item')->join('obatbhp_ok as medicine', 'medicine.kd_obat', '=', 'item.kd_obat')
            ->where('item.no_rawat', $number)->get(['medicine.nm_obat', 'item.hargasatuan', 'item.jumlah']) as $medicine) {
            $rows->push($this->line('Obat', $medicine->nm_obat, (float) $medicine->hargasatuan, (float) $medicine->jumlah));
        }
        $medicines = $this->table('detail_pemberian_obat as item')->join('databarang as medicine', 'medicine.kode_brng', '=', 'item.kode_brng')
            ->where('item.no_rawat', $number)->orderBy('medicine.nama_brng')->groupBy('medicine.kode_brng', 'medicine.nama_brng')
            ->selectRaw('medicine.nama_brng, SUM(item.jml) AS qty, SUM(COALESCE(item.embalase, 0) + COALESCE(item.tuslah, 0)) AS extra, SUM(item.total) AS total')->get();
        foreach ($medicines as $medicine) {
            $qty = (float) $medicine->qty;
            $unit = $qty === 0.0 ? 0 : ($medicine->total - $medicine->extra) / $qty;
            $rows->push($this->line('Obat', $medicine->nama_brng, $unit, $qty, (float) $medicine->extra, (float) $medicine->total));
        }
        $drugTotal = $rows->where('category', 'Obat')->sum('total');
        if ($drugTotal > 0 && $this->table('set_nota')->value('tampilkan_ppnobat_ralan') === 'Yes') {
            $rows->push($this->line('Obat', 'PPN Obat', round($drugTotal * 0.11)));
        }

        foreach ([
            ['tambahan_biaya', 'nama_biaya', 'besar_biaya', 'Tambahan', 1],
            ['pengurangan_biaya', 'nama_pengurangan', 'besar_pengurangan', 'Potongan', -1],
        ] as [$table, $name, $amount, $category, $sign]) {
            foreach ($this->table($table)->where('no_rawat', $number)->get([$name, $amount]) as $item) {
                $rows->push($this->line($category, $item->$name, (float) $item->$amount, total: $sign * (float) $item->$amount));
            }
        }

        return $rows;
    }

    public function receipt(string $number): ?object
    {
        return $this->table('nota_jalan')->where('no_rawat', $number)->first(['no_nota', 'tanggal', 'jam']);
    }

    public function payments(object $visit, ?object $receipt): array
    {
        $number = $visit->no_rawat;
        $recordedPayments = $this->table('detail_nota_jalan')->where('no_rawat', $number)->get()->keyBy('nama_bayar');
        $recordedReceivables = $this->table('detail_piutang_pasien')->where('no_rawat', $number)->get()->keyBy('nama_bayar');
        $accounts = $this->table('akun_bayar')->orderBy('nama_bayar')->get(['nama_bayar', 'ppn'])->keyBy('nama_bayar');
        $receivableAccounts = $this->table('akun_piutang')->orderBy('nama_bayar')->get(['nama_bayar'])->keyBy('nama_bayar');
        $payments = $accounts->union($recordedPayments)->map(function (object $account, string $name) use ($recordedPayments): array {
            $record = $recordedPayments->get($name);

            return ['name' => $name, 'amount' => isset($record->besar_bayar) ? (float) $record->besar_bayar : null,
                'rate' => (float) ($account->ppn ?? 0), 'tax' => (float) ($record->besarppn ?? 0)];
        })->values()->all();
        $receivables = $receivableAccounts->union($recordedReceivables)->map(function (object $account, string $name) use ($recordedReceivables): array {
            $record = $recordedReceivables->get($name);
            $due = $record->tgltempo ?? now('Asia/Jakarta')->toDateString();

            return ['name' => $name, 'amount' => isset($record->totalpiutang) ? (float) $record->totalpiutang : null,
                'balance' => isset($record->sisapiutang) ? (float) $record->sisapiutang : null,
                'due' => $due === '0000-00-00' ? '' : $due];
        })->values()->all();

        $charges = $this->charges($visit);
        $groups = $charges['rows']->groupBy('category');
        $categories = [
            'Laboratorium' => ['Laborat'],
            'Radiologi' => ['Radiologi'],
            'Tarif Dokter' => ['Ralan Dokter', 'Ralan Dokter Paramedis'],
            'Tambahan' => ['Tambahan'],
            'Potongan' => ['Potongan'],
            'Obat' => ['Obat'],
            'Tarif Paramedis' => ['Ralan Paramedis'],
            'Administrasi' => ['Registrasi'],
            'Sarpras' => ['Sarpras'],
        ];
        $categoryAmounts = collect($categories)->map(fn (array $keys): float => collect($keys)
            ->sum(fn (string $category): float => (float) ($groups->get($category)?->sum('total') ?? 0)));

        return [
            'posted' => $charges['saved'] || $receipt !== null || $visit->stts === 'Batal' || $visit->status_bayar === 'Sudah Bayar' || $recordedPayments->isNotEmpty() || $recordedReceivables->isNotEmpty(),
            'categoryAmounts' => $categoryAmounts->all(),
            'version' => $this->chargeVersion($charges['rows']),
            'otherCharges' => $charges['total'] - $categoryAmounts->sum(),
            'total' => $charges['total'],
            'payments' => $payments,
            'receivables' => $receivables,
        ];
    }

    public function chargeVersion(Collection $rows): string
    {
        return hash('sha256', $rows->map(fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR))
            ->sort()->values()->implode("\n"));
    }

    public function requests(string $number): Collection
    {
        $rows = collect();
        foreach ([
            ['permintaan_lab', 'Laborat', 'noorder', 'tgl_permintaan', 'jam_permintaan', 'dokter_perujuk', 'tgl_hasil'],
            ['permintaan_labpa', 'Patologi Anatomi', 'noorder', 'tgl_permintaan', 'jam_permintaan', 'dokter_perujuk', 'tgl_hasil'],
            ['permintaan_labmb', 'Mikrobiologi', 'noorder', 'tgl_permintaan', 'jam_permintaan', 'dokter_perujuk', 'tgl_hasil'],
            ['permintaan_radiologi', 'Radiologi', 'noorder', 'tgl_permintaan', 'jam_permintaan', 'dokter_perujuk', 'tgl_hasil'],
            ['resep_obat', 'Farmasi', 'no_resep', 'tgl_peresepan', 'jam_peresepan', 'kd_dokter', 'tgl_perawatan'],
        ] as [$table, $type, $id, $date, $time, $doctor, $completed]) {
            $query = $this->table($table.' as item')->leftJoin('dokter as doctor', 'doctor.kd_dokter', '=', 'item.'.$doctor)
                ->where('item.no_rawat', $number)->whereIn('item.status', ['ralan', 'Ralan']);
            if ($table === 'resep_obat') {
                $query->where('item.'.$date, '<>', '0000-00-00');
            }
            foreach ($query->get(["item.$id as number", "item.$date as date", "item.$time as time", 'doctor.nm_dokter',
                "item.$completed as completed"]) as $request) {
                $rows->push((array) $request + ['type' => $type, 'served' => filled($request->completed) && $request->completed !== '0000-00-00']);
            }
        }

        return $rows->sortByDesc(fn (array $row): string => $row['date'].' '.$row['time'])->values();
    }

    private function line(string $category, string $name, float $unit, float $qty = 1, float $extra = 0, ?float $total = null): array
    {
        return ['category' => $category, 'name' => $name, 'unit' => $unit, 'qty' => $qty, 'extra' => $extra, 'total' => $total ?? ($unit * $qty + $extra)];
    }

    private function table(string $table): Builder
    {
        return DB::connection('khanza')->table($table);
    }
}
