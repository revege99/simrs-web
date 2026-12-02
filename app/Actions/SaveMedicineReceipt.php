<?php

namespace App\Actions;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveMedicineReceipt
{
    private const SELLING_PRICES = ['ralan', 'kelas1', 'kelas2', 'kelas3', 'utama', 'vip', 'vvip', 'beliluar', 'jualbebas', 'karyawan'];

    public function handle(array $header, array $items, string $actor, bool $canUpdateMaster): void
    {
        $db = DB::connection('khanza');
        $now = now('Asia/Jakarta');
        $batchStock = config('simrs.pharmacy.batch_stock');

        $db->transaction(function () use ($db, $header, $items, $actor, $canUpdateMaster, $now, $batchStock): void {
            $invoice = $header['invoice'];
            if ($db->table('pemesanan')->where('no_faktur', $invoice)->lockForUpdate()->first(['no_faktur'])) {
                $this->reject('Nomor faktur sudah terdaftar.');
            }
            $supplier = $db->table('datasuplier')->where('kode_suplier', $header['supplier'])->value('nama_suplier');
            $location = $db->table('bangsal')->where('kd_bangsal', $header['location'])->where('status', '1')->value('nm_bangsal');
            if ($supplier === null || $location === null || ! $db->table('petugas')->where('nip', $header['officer'])->where('status', '1')->exists()) {
                $this->reject('Periksa kembali supplier, petugas, dan lokasi penerimaan.');
            }

            $master = $db->table('databarang')->where('status', '1')->whereIn('kode_brng', array_column($items, 'code'))
                ->orderBy('kode_brng')->lockForUpdate()->get()->keyBy('kode_brng');
            $posted = [];
            $subtotal = $discount = 0;
            $pricing = null;
            foreach ($items as $line) {
                $code = $line['code'];
                $item = $master->get($code);
                if ($item === null || ! filled($item->kode_sat) || ! filled($item->kode_satbesar)) {
                    $this->reject('Barang '.$code.' sudah tidak aktif atau satuannya belum lengkap.');
                }
                $pack = $item->kode_satbesar === $item->kode_sat ? 1 : (float) $item->isi;
                if ($pack <= 0 || $pack !== (float) $line['pack'] || $item->kode_satbesar !== $line['unit']) {
                    $this->reject('Konversi satuan barang '.$code.' berubah atau belum lengkap. Segarkan katalog.');
                }
                $qty = (float) $line['quantity'];
                $stock = round($qty * $pack, 6);
                $batch = $line['batch'] ?? '';
                $expiry = $line['expiry'] ?? null;
                if ($stock <= 0 || $stock > 1000000000 || (($batchStock || $batch !== '') && ($batch === '' || $expiry === null))) {
                    $this->reject('Periksa jumlah stok, nomor batch, dan kedaluwarsa barang '.$code.'.');
                }
                if ($line['updateMaster'] && ! $canUpdateMaster) {
                    $this->reject('Hak akses master obat diperlukan untuk memakai kolom G.');
                }
                $lineSubtotal = (int) round($qty * (float) $line['price'] * 100);
                $lineDiscount = (int) round($lineSubtotal * (float) $line['discount'] / 100);
                $subtotal += $lineSubtotal;
                $discount += $lineDiscount;
                $cost = [
                    'h_beli' => round($lineSubtotal / 100 / $stock),
                    'dasar' => round(($lineSubtotal - $lineDiscount) / 100 / $stock),
                ];
                $prices = (array) $item;
                $prices = array_intersect_key($prices, array_flip(self::SELLING_PRICES));
                if ($line['updateMaster']) {
                    $pricing ??= $db->table('set_harga_obat')->first();
                    [$cost, $prices] = $this->masterPrices($db, $item, $pricing, $lineSubtotal, $lineDiscount, $stock, (float) $header['tax']);
                }

                $posted[] = [
                    'detail' => ['no_faktur' => $invoice, 'kode_brng' => $code, 'kode_sat' => $item->kode_satbesar,
                        'jumlah' => $qty, 'h_pesan' => (float) $line['price'], 'subtotal' => $lineSubtotal / 100,
                        'dis' => (float) $line['discount'], 'besardis' => $lineDiscount / 100, 'total' => ($lineSubtotal - $lineDiscount) / 100,
                        'no_batch' => $batch, 'jumlah2' => $stock, 'kadaluarsa' => $expiry],
                    'prices' => $cost + $prices,
                    'updateMaster' => $line['updateMaster'],
                ];
            }

            $net = $subtotal - $discount;
            if ($net <= 0 || $net > 100000000000000) {
                $this->reject('Total penerimaan setelah diskon harus lebih dari nol dan dalam batas yang didukung.');
            }
            $tax = (int) round($net * (float) $header['tax'] / 100);
            $stamp = (int) round((float) $header['stamp'] * 100);
            $db->table('pemesanan')->insert([
                'no_faktur' => $invoice, 'no_order' => $header['order'], 'kode_suplier' => $header['supplier'],
                'nip' => $header['officer'], 'tgl_pesan' => $header['arrival'], 'tgl_faktur' => $header['date'],
                'tgl_tempo' => $header['due'], 'kd_bangsal' => $header['location'], 'status' => 'Belum Dibayar',
                'total1' => $subtotal / 100, 'potongan' => $discount / 100, 'total2' => $net / 100,
                'ppn' => $tax / 100, 'meterai' => $stamp / 100, 'tagihan' => ($net + $tax + $stamp) / 100,
            ]);

            foreach ($posted as $record) {
                $detail = $record['detail'];
                $db->table('detailpesan')->insert($detail);
                $key = ['kode_brng' => $detail['kode_brng'], 'kd_bangsal' => $header['location'],
                    'no_batch' => $batchStock ? $detail['no_batch'] : '', 'no_faktur' => $batchStock ? $invoice : ''];
                $stockQuery = $db->table('gudangbarang')->where($key);
                $before = $stockQuery->lockForUpdate()->first(['stok']);
                $previous = (float) ($before->stok ?? 0);
                $added = $detail['jumlah2'];
                if ($before === null) {
                    $db->table('gudangbarang')->insert($key + ['stok' => $added]);
                } else {
                    $stockQuery->increment('stok', $added);
                }
                $db->table('riwayat_barang_medis')->insert($key + [
                    'stok_awal' => $previous, 'masuk' => $added, 'keluar' => 0, 'stok_akhir' => $previous + $added,
                    'posisi' => 'Penerimaan', 'tanggal' => $now->toDateString(), 'jam' => $now->format('H:i:s'),
                    'petugas' => $actor, 'status' => 'Simpan',
                    'keterangan' => mb_substr($invoice.' '.$header['order'].' '.$supplier, 0, 100),
                ]);
                if ($detail['no_batch'] !== '') {
                    $db->table('data_batch')->insert([
                        'kode_brng' => $detail['kode_brng'], 'no_batch' => $detail['no_batch'], 'no_faktur' => $invoice,
                        'tgl_beli' => $header['arrival'], 'tgl_kadaluarsa' => $detail['kadaluarsa'], 'asal' => 'Penerimaan',
                        'jumlahbeli' => $added, 'sisa' => $added,
                    ] + $record['prices']);
                }
                if ($record['updateMaster']) {
                    $db->table('databarang')->where('kode_brng', $detail['kode_brng'])
                        ->update($record['prices'] + ['expire' => $detail['kadaluarsa']]);
                }
            }
            $this->writeJournal($db, $invoice, $now->toDateString(), $now->format('H:i:s'), $location, $actor, $net + $stamp, $tax);
        }, attempts: 3);
    }

    private function masterPrices(Connection $db, object $item, ?object $setting, int $subtotal, int $discount, float $stock, float $tax): array
    {
        $markup = match ($setting?->setharga) {
            'Umum' => $db->table('setpenjualanumum')->first(),
            'Per Jenis' => $db->table('setpenjualan')->where('kdjns', $item->kdjns)->first(),
            'Per Barang' => $db->table('setpenjualanperbarang')->where('kode_brng', $item->kode_brng)->first(),
            default => null,
        };
        if ($markup === null || ! in_array($setting->hargadasar, ['Harga Beli', 'Harga Diskon'], true)) {
            $this->reject('Aturan harga jual Khanza untuk '.$item->kode_brng.' belum lengkap.');
        }
        $factor = $setting->ppn === 'Yes' ? 1 + $tax / 100 : 1;
        $gross = $subtotal / 100 / $stock * $factor;
        $net = ($subtotal - $discount) / 100 / $stock * $factor;
        $basis = $setting->hargadasar === 'Harga Beli' ? $gross : $net;
        $prices = [];
        foreach (self::SELLING_PRICES as $field) {
            $prices[$field] = round($basis * (1 + (float) $markup->{$field} / 100));
        }

        return [['h_beli' => round($basis), 'dasar' => round($net)], $prices];
    }

    private function writeJournal(Connection $db, string $invoice, string $date, string $time, string $location, string $actor, int $inventory, int $tax): void
    {
        $accounts = $db->table('set_akun')->first(['Pemesanan_Obat', 'PPN_Masukan', 'Kontra_Pemesanan_Obat']);
        $entries = [];
        foreach ([[$accounts->Pemesanan_Obat ?? '', $inventory, 0], [$accounts->PPN_Masukan ?? '', $tax, 0],
            [$accounts->Kontra_Pemesanan_Obat ?? '', 0, $inventory + $tax]] as [$account, $debit, $credit]) {
            if ($debit + $credit === 0) {
                continue;
            }
            if (! filled($account)) {
                $this->reject('Akun jurnal penerimaan di Khanza belum lengkap.');
            }
            $entries[$account] ??= ['kd_rek' => $account, 'debet' => 0, 'kredit' => 0];
            $entries[$account]['debet'] += $debit;
            $entries[$account]['kredit'] += $credit;
        }
        $prefix = 'JR'.str_replace('-', '', $date);
        $last = $db->table('jurnal')->whereBetween('no_jurnal', [$prefix.'000000', $prefix.'999999'])
            ->orderByDesc('no_jurnal')->lockForUpdate()->value('no_jurnal');
        $sequence = $last === null ? 1 : (int) substr($last, -6) + 1;
        if ($sequence > 999999) {
            $this->reject('Nomor jurnal untuk hari ini sudah habis.');
        }
        $number = $prefix.sprintf('%06d', $sequence);
        $db->table('jurnal')->insert([
            'no_jurnal' => $number, 'no_bukti' => $invoice, 'tgl_jurnal' => $date, 'jam_jurnal' => $time,
            'jenis' => 'U', 'keterangan' => 'PENERIMAAN BARANG DI '.mb_strtoupper($location).', OLEH '.$actor,
        ]);
        $db->table('detailjurnal')->insert(array_map(fn (array $entry): array => [
            'no_jurnal' => $number, 'kd_rek' => $entry['kd_rek'], 'debet' => $entry['debet'] / 100, 'kredit' => $entry['kredit'] / 100,
        ], array_values($entries)));
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['receipt' => $message]);
    }
}
