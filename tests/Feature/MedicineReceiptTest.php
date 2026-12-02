<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

afterEach(fn () => DB::purge('khanza'));

test('medicine receipt posts stock and balanced journal atomically and prevents duplicate invoices', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    config(['simrs.pharmacy.batch_stock' => true]);
    $prices = 'ralan kelas1 kelas2 kelas3 utama vip vvip beliluar jualbebas karyawan';
    foreach ([
        'datasuplier' => 'kode_suplier nama_suplier',
        'bangsal' => 'kd_bangsal nm_bangsal status',
        'petugas' => 'nip nama status',
        'kodesatuan' => 'kode_sat satuan',
        'databarang' => 'kode_brng nama_brng kode_sat kode_satbesar isi expire status h_beli dasar '.$prices,
        'pemesanan' => 'no_faktur no_order kode_suplier nip tgl_pesan tgl_faktur tgl_tempo kd_bangsal status total1 potongan total2 ppn meterai tagihan',
        'detailpesan' => 'no_faktur kode_brng kode_sat jumlah h_pesan subtotal dis besardis total no_batch jumlah2 kadaluarsa',
        'gudangbarang' => 'kode_brng kd_bangsal no_batch no_faktur stok',
        'riwayat_barang_medis' => 'kode_brng kd_bangsal no_batch no_faktur stok_awal masuk keluar stok_akhir posisi tanggal jam petugas status keterangan',
        'data_batch' => 'kode_brng no_batch no_faktur tgl_beli tgl_kadaluarsa asal jumlahbeli sisa h_beli dasar '.$prices,
        'set_akun' => 'Pemesanan_Obat PPN_Masukan Kontra_Pemesanan_Obat',
        'set_harga_obat' => 'setharga hargadasar ppn',
        'setpenjualanumum' => $prices,
        'jurnal' => 'no_jurnal no_bukti tgl_jurnal jam_jurnal jenis keterangan',
        'detailjurnal' => 'no_jurnal kd_rek debet kredit',
    ] as $name => $columns) {
        Schema::connection('khanza')->create($name, function (Blueprint $table) use ($columns, $name): void {
            foreach (explode(' ', $columns) as $column) {
                $table->string($column)->nullable();
            }
            if ($name === 'pemesanan') {
                $table->primary('no_faktur');
            }
        });
    }
    $db = DB::connection('khanza');
    $db->table('datasuplier')->insert(['kode_suplier' => 'SUP', 'nama_suplier' => 'Supplier Uji']);
    $db->table('bangsal')->insert(['kd_bangsal' => 'GD', 'nm_bangsal' => 'Gudang', 'status' => '1']);
    $db->table('petugas')->insert(['nip' => 'P1', 'nama' => 'Petugas Uji', 'status' => '1']);
    $db->table('databarang')->insert(['kode_brng' => 'O1', 'nama_brng' => 'Barang Uji', 'kode_sat' => 'TAB', 'kode_satbesar' => 'BOX', 'isi' => 10, 'status' => '1', 'h_beli' => 300]);
    $db->table('set_harga_obat')->insert(['setharga' => 'Umum', 'hargadasar' => 'Harga Diskon', 'ppn' => 'No']);
    $db->table('setpenjualanumum')->insert(array_fill_keys(explode(' ', $prices), 20));
    $db->table('set_akun')->insert(['Pemesanan_Obat' => 'INV', 'Kontra_Pemesanan_Obat' => 'HTG']);

    $header = ['invoice' => 'PB20261128001', 'order' => 'SP1', 'arrival' => '2026-11-28', 'date' => '2026-11-28', 'due' => '2026-12-05',
        'supplier' => 'SUP', 'officer' => 'P1', 'location' => 'GD', 'tax' => 11, 'stamp' => 1000];
    $lines = [['code' => 'O1', 'unit' => 'BOX', 'pack' => 10, 'quantity' => 2, 'price' => 5000, 'discount' => 10,
        'batch' => 'BT1', 'expiry' => '2028-01-01', 'updateMaster' => true]];

    $page = Livewire::test('menu.medicine-receipt')
        ->call('confirmReceipt', $header, $lines)
        ->assertSee('Konfirmasi penerimaan barang');
    $this->assertDatabaseCount('pemesanan', 0, 'khanza');
    $page->call('saveReceipt')->assertHasErrors('receipt');
    foreach (['pemesanan', 'detailpesan', 'gudangbarang', 'riwayat_barang_medis', 'data_batch', 'jurnal'] as $table) {
        $this->assertDatabaseCount($table, 0, 'khanza');
    }
    $this->assertDatabaseHas('databarang', ['kode_brng' => 'O1', 'h_beli' => 300], 'khanza');

    $db->table('set_akun')->update(['PPN_Masukan' => 'PPN']);
    $page->call('saveReceipt')->assertHasNoErrors()->assertDispatched('medicine-receipt-saved');
    $this->assertDatabaseHas('pemesanan', ['no_faktur' => $header['invoice'], 'status' => 'Belum Dibayar', 'tagihan' => 10990], 'khanza');
    $this->assertDatabaseHas('detailpesan', ['kode_sat' => 'BOX', 'jumlah' => 2, 'jumlah2' => 20, 'total' => 9000], 'khanza');
    $this->assertDatabaseHas('gudangbarang', ['no_faktur' => $header['invoice'], 'no_batch' => 'BT1', 'stok' => 20], 'khanza');
    $this->assertDatabaseHas('riwayat_barang_medis', ['posisi' => 'Penerimaan', 'masuk' => 20, 'stok_akhir' => 20], 'khanza');
    $this->assertDatabaseHas('data_batch', ['no_batch' => 'BT1', 'sisa' => 20], 'khanza');
    $this->assertDatabaseHas('databarang', ['kode_brng' => 'O1', 'expire' => '2028-01-01', 'dasar' => 450, 'ralan' => 540], 'khanza');
    $this->assertDatabaseHas('detailjurnal', ['kd_rek' => 'INV', 'debet' => 10000], 'khanza');
    $this->assertDatabaseHas('detailjurnal', ['kd_rek' => 'PPN', 'debet' => 990], 'khanza');
    $this->assertDatabaseHas('detailjurnal', ['kd_rek' => 'HTG', 'kredit' => 10990], 'khanza');

    $page->call('confirmReceipt', $header, $lines)->call('saveReceipt')->assertHasErrors('receipt');
    $this->assertDatabaseCount('pemesanan', 1, 'khanza');
    $this->assertDatabaseCount('riwayat_barang_medis', 1, 'khanza');

    config(['simrs.pharmacy.batch_stock' => false]);
    $db->table('gudangbarang')->insert(['kode_brng' => 'O1', 'kd_bangsal' => 'GD', 'no_batch' => '', 'no_faktur' => '', 'stok' => 5]);
    $page->call('confirmReceipt', array_replace($header, ['invoice' => 'PB20261128002']), [
        array_replace($lines[0], ['batch' => null, 'expiry' => null, 'updateMaster' => false]),
    ])->call('saveReceipt')->assertHasNoErrors();
    $this->assertDatabaseHas('gudangbarang', ['no_faktur' => '', 'no_batch' => '', 'stok' => 25], 'khanza');
    $this->assertDatabaseCount('data_batch', 1, 'khanza');
    $this->assertDatabaseHas('databarang', ['kode_brng' => 'O1', 'expire' => '2028-01-01', 'dasar' => 450], 'khanza');
});
