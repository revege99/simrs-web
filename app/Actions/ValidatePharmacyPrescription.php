<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ValidatePharmacyPrescription
{
    /** @param list<array{code: string, quantity: numeric-string|float|int, directions: string}> $items */
    public function handle(string $number, string $date, string $time, array $items, array $original, User $operator): void
    {
        $db = DB::connection('khanza');
        $now = now('Asia/Jakarta');
        $moment = $date.' '.$time;
        $actor = $operator->khanza_staff_code ?? 'Admin Khanza';

        $db->transaction(function () use ($db, $number, $date, $time, $items, $original, $actor, $operator, $now, $moment): void {
            $reference = $db->table('resep_obat')->where('no_resep', $number)->first(['no_rawat']);
            abort_if($reference === null, 404);
            $visit = $db->table('reg_periksa')->where('no_rawat', $reference->no_rawat)->lockForUpdate()->first();
            $recipe = $db->table('resep_obat')->where('no_resep', $number)->lockForUpdate()->first();
            abort_if($recipe === null || $visit === null || $recipe->no_rawat !== $reference->no_rawat, 404);

            if ($recipe->status !== 'ralan' || config('simrs.pharmacy.batch_stock')
                || $db->table('resep_dokter_racikan')->where('no_resep', $number)->lockForUpdate()->first(['no_resep'])
                || $db->table('set_input_parsial')->where('kd_pj', $visit->kd_pj)->exists()) {
                $this->reject('Resep ini perlu diproses di Khanza Desktop.');
            }

            if (! in_array($recipe->tgl_perawatan, [null, '0000-00-00'], true)
                || ! in_array($recipe->tgl_penyerahan, [null, '0000-00-00'], true)
                || $visit->stts === 'Batal' || $visit->status_bayar !== 'Belum Bayar'
                || $db->table('billing')->where('no_rawat', $visit->no_rawat)->lockForUpdate()->first(['no_rawat'])) {
                $this->reject('Resep sudah diproses, kunjungan dibatalkan, atau billing sudah tercatat.');
            }

            if ($moment < $recipe->tgl_peresepan.' '.$recipe->jam_peresepan
                || $moment < $visit->tgl_registrasi.' '.$visit->jam_reg || $moment > $now->format('Y-m-d H:i:s')) {
                $this->reject('Waktu validasi harus setelah registrasi dan peresepan, serta tidak melebihi waktu sekarang.');
            }

            $current = $db->table('resep_dokter')->where('no_resep', $number)->orderBy('kode_brng')->lockForUpdate()
                ->get(['kode_brng as code', 'jml as quantity', 'aturan_pakai as directions'])
                ->map(fn (object $item): array => [(string) $item->code, (float) $item->quantity, (string) $item->directions])->all();
            $reviewed = array_map(fn (array $item): array => [(string) $item['code'], (float) $item['quantity'], (string) $item['directions']], $original);
            if ($current !== $reviewed) {
                $this->reject('Resep dokter berubah selama ditinjau. Muat ulang halaman sebelum menyimpan.');
            }

            $delivery = ['tgl_perawatan' => $date, 'jam' => $time, 'no_rawat' => $visit->no_rawat];
            if ($db->table('detail_pemberian_obat')->where($delivery)->lockForUpdate()->first(['no_rawat'])) {
                $this->reject('Waktu ini sudah dipakai untuk pemberian obat pada kunjungan tersebut. Pilih waktu lain.');
            }

            $depot = config('simrs.pharmacy.depot')
                ?: $db->table('set_depo_ralan')->where('kd_poli', $visit->kd_poli)->value('kd_bangsal')
                ?: $db->table('set_lokasi')->value('kd_bangsal');
            if (! filled($depot)) {
                $this->reject('Depo obat belum ditetapkan.');
            }

            $markup = (float) $db->table('set_harga_obat_ralan')->where('kd_pj', $visit->kd_pj)->value('hargajual');
            $sales = $cost = 0;
            foreach ($items as $item) {
                [$itemSales, $itemCost] = $this->recordMedicine($db, $delivery, $depot, $actor, $number, $markup, $item, $now->format('Y-m-d H:i:s'));
                $sales += $itemSales;
                $cost += $itemCost;
            }

            $this->journal($db, $now->toDateString(), $now->format('H:i:s'), $visit->no_rawat, $number, $actor, $operator->id, $sales, $cost);
            $db->table('resep_obat')->where('no_resep', $number)->update(['tgl_perawatan' => $date, 'jam' => $time]);
        }, attempts: 3);
    }

    private function recordMedicine(Connection $db, array $delivery, string $depot, string $actor, string $number, float $markup, array $item, string $postedAt): array
    {
        $medicine = $db->table('databarang')->where('kode_brng', $item['code'])->where('status', '1')
            ->first(['kode_brng', 'ralan', 'h_beli', 'dasar']);
        if ($medicine === null || ! is_numeric($medicine->dasar) || ! is_numeric($medicine->ralan) || ! is_numeric($medicine->h_beli)) {
            $this->reject('Obat '.$item['code'].' tidak aktif atau harga obat belum lengkap.');
        }

        $quantity = (float) $item['quantity'];
        $stockKey = ['kode_brng' => $medicine->kode_brng, 'kd_bangsal' => $depot, 'no_batch' => '', 'no_faktur' => ''];
        $stock = $db->table('gudangbarang')->where($stockKey);
        $balance = (clone $stock)->lockForUpdate()->first(['stok']);
        if ($balance === null || (float) $balance->stok < $quantity) {
            $this->reject('Stok depo tidak cukup untuk obat '.$medicine->kode_brng.'.');
        }

        $price = round($markup > 0 ? (float) $medicine->h_beli * (1 + $markup / 100) : (float) $medicine->ralan);
        $cost = (float) $medicine->dasar;
        if (! is_finite($price) || ! is_finite($cost) || $price < 0 || $cost < 0) {
            $this->reject('Harga obat '.$medicine->kode_brng.' tidak valid.');
        }
        $total = round($price * $quantity);
        $db->table('detail_pemberian_obat')->insert($delivery + $stockKey + [
            'h_beli' => $cost, 'biaya_obat' => $price, 'jml' => $quantity, 'embalase' => 0,
            'tuslah' => 0, 'total' => $total, 'status' => 'Ralan',
        ]);
        $db->table('aturan_pakai')->insert($delivery + ['kode_brng' => $medicine->kode_brng, 'aturan' => $item['directions']]);
        $stock->decrement('stok', $quantity);
        [$postedDate, $postedTime] = explode(' ', $postedAt);
        $db->table('riwayat_barang_medis')->insert($stockKey + [
            'stok_awal' => $balance->stok, 'masuk' => 0, 'keluar' => $quantity,
            'stok_akhir' => (float) $balance->stok - $quantity, 'posisi' => 'Pemberian Obat',
            'tanggal' => $postedDate, 'jam' => $postedTime, 'petugas' => $actor, 'status' => 'Simpan',
            'keterangan' => $delivery['no_rawat'].' / Resep '.$number,
        ]);

        return [$total, round($cost * $quantity)];
    }

    private function journal(Connection $db, string $date, string $time, string $visit, string $recipe, string $actor, int $operatorId, float $sales, float $cost): void
    {
        if ($sales === 0.0 && $cost === 0.0) {
            return;
        }

        $accounts = $db->table('set_akun_ralan')->first([
            'Suspen_Piutang_Obat_Ralan', 'Obat_Ralan', 'HPP_Obat_Rawat_Jalan', 'Persediaan_Obat_Rawat_Jalan',
        ]);
        $entries = [];
        foreach ([
            [$accounts->Suspen_Piutang_Obat_Ralan ?? null, $sales, 0],
            [$accounts->Obat_Ralan ?? null, 0, $sales],
            [$accounts->HPP_Obat_Rawat_Jalan ?? null, $cost, 0],
            [$accounts->Persediaan_Obat_Rawat_Jalan ?? null, 0, $cost],
        ] as [$code, $debit, $credit]) {
            if ($debit + $credit === 0.0) {
                continue;
            }
            if (! filled($code)) {
                $this->reject('Akun jurnal obat Rawat Jalan belum lengkap.');
            }
            $entries[$code] ??= ['kd_rek' => $code, 'debet' => 0, 'kredit' => 0];
            $entries[$code]['debet'] += $debit;
            $entries[$code]['kredit'] += $credit;
        }

        $prefix = 'JR'.str_replace('-', '', $date);
        $last = $db->table('jurnal')->whereBetween('no_jurnal', [$prefix.'000000', $prefix.'999999'])
            ->orderByDesc('no_jurnal')->lockForUpdate()->first(['no_jurnal']);
        $sequence = $last === null ? 1 : (int) substr($last->no_jurnal, -6) + 1;
        if ($sequence > 999999) {
            $this->reject('Nomor jurnal untuk hari ini sudah habis.');
        }

        $number = $prefix.sprintf('%06d', $sequence);
        $db->table('jurnal')->insert([
            'no_jurnal' => $number, 'no_bukti' => $visit, 'tgl_jurnal' => $date, 'jam_jurnal' => $time,
            'jenis' => 'U', 'keterangan' => 'PEMBERIAN OBAT RAWAT JALAN, RESEP '.$recipe.', PETUGAS '.$actor.' (WEB '.$operatorId.')',
        ]);
        $db->table('detailjurnal')->insert(array_map(fn (array $entry): array => ['no_jurnal' => $number] + $entry, $entries));
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['submission' => $message]);
    }
}
