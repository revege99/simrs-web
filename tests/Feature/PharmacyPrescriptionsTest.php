<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2026, 11, 25)->setTime(18, 15));
    $schema = Schema::connection('khanza');
    foreach ([
        'reg_periksa' => ['no_rawat', 'no_rkm_medis', 'kd_poli', 'kd_pj', 'stts', 'status_bayar', 'tgl_registrasi', 'jam_reg'],
        'pasien' => ['no_rkm_medis', 'nm_pasien'],
        'dokter' => ['kd_dokter', 'nm_dokter'],
        'poliklinik' => ['kd_poli', 'nm_poli'],
        'penjab' => ['kd_pj', 'png_jawab'],
        'resep_obat' => ['no_resep', 'no_rawat', 'kd_dokter', 'status', 'tgl_peresepan', 'jam_peresepan', 'tgl_perawatan', 'jam', 'tgl_penyerahan', 'jam_penyerahan'],
        'resep_dokter' => ['no_resep', 'kode_brng', 'aturan_pakai', 'jml'],
        'resep_dokter_racikan' => ['no_resep', 'no_racik', 'nama_racik', 'aturan_pakai', 'jml_dr'],
        'resep_dokter_racikan_detail' => ['no_resep', 'no_racik', 'kode_brng', 'jml'],
        'databarang' => ['kode_brng', 'nama_brng', 'kode_sat', 'status', 'ralan', 'h_beli', 'dasar'],
        'gudangbarang' => ['kode_brng', 'kd_bangsal', 'no_batch', 'no_faktur', 'stok'],
        'billing' => ['no_rawat'],
        'set_input_parsial' => ['kd_pj'],
        'set_harga_obat_ralan' => ['kd_pj', 'hargajual'],
        'detail_pemberian_obat' => ['tgl_perawatan', 'jam', 'no_rawat', 'kode_brng', 'h_beli', 'biaya_obat', 'jml', 'embalase', 'tuslah', 'total', 'status', 'kd_bangsal', 'no_batch', 'no_faktur'],
        'aturan_pakai' => ['tgl_perawatan', 'jam', 'no_rawat', 'kode_brng', 'aturan'],
        'riwayat_barang_medis' => ['kode_brng', 'stok_awal', 'masuk', 'keluar', 'stok_akhir', 'posisi', 'tanggal', 'jam', 'petugas', 'kd_bangsal', 'status', 'no_batch', 'no_faktur', 'keterangan'],
        'set_akun_ralan' => ['Suspen_Piutang_Obat_Ralan', 'Obat_Ralan', 'HPP_Obat_Rawat_Jalan', 'Persediaan_Obat_Rawat_Jalan'],
        'jurnal' => ['no_jurnal', 'no_bukti', 'tgl_jurnal', 'jam_jurnal', 'jenis', 'keterangan'],
        'detailjurnal' => ['no_jurnal', 'kd_rek', 'debet', 'kredit'],
    ] as $table => $columns) {
        $schema->create($table, function (Blueprint $definition) use ($columns): void {
            foreach ($columns as $column) {
                $definition->string($column)->nullable();
            }
        });
    }

    $db = DB::connection('khanza');
    $db->table('pasien')->insert(['no_rkm_medis' => '000001', 'nm_pasien' => 'Pasien Farmasi Uji']);
    $db->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Farmasi Uji']);
    $db->table('poliklinik')->insert(['kd_poli' => 'P01', 'nm_poli' => 'Poli Uji']);
    $db->table('penjab')->insert(['kd_pj' => 'PJ1', 'png_jawab' => 'Penjamin Uji']);
    $db->table('reg_periksa')->insert(['no_rawat' => 'RW1', 'no_rkm_medis' => '000001', 'kd_poli' => 'P01', 'kd_pj' => 'PJ1']);

    foreach ([
        ['202611260001', 'ralan', '2026-11-26', '0000-00-00'],
        ['202611260002', 'ranap', '2026-11-26', null],
        ['202611260003', 'ranap', '2026-11-26', '2026-11-26'],
        ['202611250001', 'ralan', '2026-11-25', '0000-00-00'],
    ] as [$number, $careType, $date, $validatedDate]) {
        $db->table('resep_obat')->insert([
            'no_resep' => $number, 'no_rawat' => 'RW1', 'kd_dokter' => 'D01', 'status' => $careType,
            'tgl_peresepan' => $date, 'jam_peresepan' => '08:00:45',
            'tgl_perawatan' => $validatedDate, 'jam' => '09:13:18',
            'tgl_penyerahan' => '0000-00-00', 'jam_penyerahan' => '00:00:00',
        ]);
    }
});

afterEach(function () {
    DB::purge('khanza');
});

test('pharmacy opens a pending validation review from a prescription link or a single selection', function () {
    config(['simrs.pharmacy.depot' => 'AP', 'simrs.pharmacy.batch_stock' => false]);
    $db = DB::connection('khanza');
    $db->table('databarang')->insert(['kode_brng' => 'A1', 'nama_brng' => 'Obat Uji Validasi', 'kode_sat' => 'TAB', 'status' => '1']);
    $db->table('resep_dokter')->insert([
        'no_resep' => '202611260001', 'kode_brng' => 'A1', 'aturan_pakai' => 'Aturan dokter uji', 'jml' => 4,
    ]);
    $db->table('gudangbarang')->insert([
        'kode_brng' => 'A1', 'kd_bangsal' => 'AP', 'no_batch' => '', 'no_faktur' => '', 'stok' => 12,
    ]);
    $url = route('farmasi.validasi', ['careType' => 'ralan', 'recipe' => '202611260001']);
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->getJson(route('farmasi.katalog-obat'))->assertForbidden();

    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $this->get(route('farmasi.index'))->assertSee('href="'.$url.'"', escape: false);
    $this->get($url)->assertOk()
        ->assertSee('Validasi Resep')
        ->assertSee('Tampilkan katalog obat')
        ->assertSeeTextInOrder(['Qty', 'Aturan Pakai', 'Kode', 'Obat', 'Satuan', 'Stok'])
        ->assertDontSee('Ganti Obat')
        ->assertSee('Obat Uji Validasi')
        ->assertSee('Aturan dokter uji')
        ->assertSee('Simpan Validasi');
    $this->get(route('farmasi.validasi', ['careType' => 'ranap', 'recipe' => '202611260001']))->assertNotFound();
    $this->get(route('farmasi.validasi', ['careType' => 'ranap', 'recipe' => '202611260003']))->assertConflict();
    $this->getJson(route('farmasi.katalog-obat'))
        ->assertExactJson(['items' => [['code' => 'A1', 'name' => 'Obat Uji Validasi', 'unit' => 'TAB']]]);

    Livewire::test('farmasi.validation', ['recipeNumber' => '202611260001', 'careType' => 'ralan'])
        ->assertSet('validationDate', '2026-11-26')
        ->assertSet('validationTime', '01:15:00')
        ->assertSet('clockRunning', true)
        ->assertSet('stock.depot', 'AP')
        ->assertSet('stock.items.A1', 12);

    Livewire::test('farmasi.prescriptions', ['section' => 'daftar'])
        ->call('openValidation')
        ->assertHasErrors('selectedRecipes')
        ->set('selectedRecipes', ['202611260001'])
        ->call('openValidation')
        ->assertRedirect($url);
});

test('posting a standard prescription writes a balanced journal and rolls back if accounts are missing', function (array $partialPayers): void {
    config(['simrs.pharmacy.depot' => 'AP', 'simrs.pharmacy.batch_stock' => false]);
    $this->travelTo(now('Asia/Jakarta')->setTime(10, 15, 42));
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));

    $db = DB::connection('khanza');
    $db->table('reg_periksa')->where('no_rawat', 'RW1')->update([
        'stts' => 'Belum', 'status_bayar' => 'Belum Bayar', 'tgl_registrasi' => '2026-11-26', 'jam_reg' => '07:00:00',
    ]);
    $db->table('set_input_parsial')->insert($partialPayers);
    $db->table('databarang')->insert([
        'kode_brng' => 'A1', 'nama_brng' => 'Obat uji', 'status' => '1', 'ralan' => 1500, 'h_beli' => 900, 'dasar' => 800,
    ]);
    $db->table('resep_dokter')->insert([
        'no_resep' => '202611260001', 'kode_brng' => 'A1', 'jml' => 5, 'aturan_pakai' => 'Aturan asli',
    ]);
    $db->table('gudangbarang')->insert(['kode_brng' => 'A1', 'kd_bangsal' => 'AP', 'no_batch' => '', 'no_faktur' => '', 'stok' => 7]);
    $items = [['code' => 'A1', 'quantity' => 2, 'directions' => 'Aturan validasi']];
    $page = Livewire::test('farmasi.validation', ['recipeNumber' => '202611260001', 'careType' => 'ralan']);

    $page->call('saveValidation', $items)->assertHasErrors('submission');
    $this->assertDatabaseHas('gudangbarang', ['kode_brng' => 'A1', 'stok' => 7], 'khanza');
    $this->assertDatabaseCount('detail_pemberian_obat', 0, 'khanza');
    $this->assertDatabaseCount('riwayat_barang_medis', 0, 'khanza');
    $this->assertDatabaseHas('resep_obat', ['no_resep' => '202611260001', 'tgl_perawatan' => '0000-00-00'], 'khanza');

    $db->table('set_akun_ralan')->insert([
        'Suspen_Piutang_Obat_Ralan' => '1', 'Obat_Ralan' => '2', 'HPP_Obat_Rawat_Jalan' => '3', 'Persediaan_Obat_Rawat_Jalan' => '4',
    ]);
    $stalePage = Livewire::test('farmasi.validation', ['recipeNumber' => '202611260001', 'careType' => 'ralan']);
    $page->call('saveValidation', $items)->assertHasNoErrors()->assertRedirect(route('farmasi.index'));
    $stalePage->call('saveValidation', $items)->assertHasErrors('submission');

    $this->assertDatabaseHas('gudangbarang', ['kode_brng' => 'A1', 'stok' => 5], 'khanza');
    $this->assertDatabaseHas('riwayat_barang_medis', ['kode_brng' => 'A1', 'stok_awal' => 7, 'keluar' => 2, 'stok_akhir' => 5], 'khanza');
    $this->assertDatabaseHas('detail_pemberian_obat', ['kode_brng' => 'A1', 'total' => 3000, 'jml' => 2], 'khanza');
    $this->assertDatabaseHas('aturan_pakai', ['kode_brng' => 'A1', 'aturan' => 'Aturan validasi'], 'khanza');
    $this->assertDatabaseHas('resep_dokter', ['kode_brng' => 'A1', 'jml' => 5, 'aturan_pakai' => 'Aturan asli'], 'khanza');
    $this->assertDatabaseHas('resep_obat', ['no_resep' => '202611260001', 'tgl_perawatan' => '2026-11-26', 'jam' => '10:15:42', 'tgl_penyerahan' => '0000-00-00'], 'khanza');
    $this->assertDatabaseCount('jurnal', 1, 'khanza');
    $this->assertDatabaseCount('detailjurnal', 4, 'khanza');
    expect((float) $db->table('detailjurnal')->sum('debet'))->toBe(4600.0)
        ->and((float) $db->table('detailjurnal')->sum('kredit'))->toBe(4600.0);
})->with([
    'standard payer' => [[]],
    'payer configured for partial entry' => [[['kd_pj' => 'PJ1']]],
]);

test('pharmacy lists prescriptions by care type, date and validation status with live search', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->get(route('farmasi.index'))
        ->assertOk()
        ->assertSee('Daftar Resep Dokter')
        ->assertSee('Penyerahan');

    Livewire::test('farmasi.prescriptions', ['section' => 'daftar'])
        ->assertSet('date', '2026-11-26')
        ->assertSet('endDate', '2026-11-26')
        ->assertSet('serviceStatus', 'pending')
        ->assertSee('202611260001')
        ->assertSee('Pilih resep 202611260001')
        ->assertSee('Penjamin Uji')
        ->assertDontSee('202611260002')
        ->assertDontSee('202611250001')
        ->set('date', '2026-11-25')
        ->assertSee('202611260001')
        ->assertSee('202611250001')
        ->set('endDate', '2026-11-25')
        ->assertDontSee('202611260001');

    $this->get(route('farmasi.rawat-inap'))->assertOk()->assertSee('202611260002')->assertDontSee('202611260001');

    Livewire::test('farmasi.prescriptions', ['section' => 'daftar', 'careType' => 'ranap'])
        ->assertSee('202611260002')
        ->assertDontSee('202611260003')
        ->set('serviceStatus', 'served')
        ->assertSee('202611260003')
        ->assertSee('09:13:18')
        ->assertDontSee('202611260002')
        ->set('search', 'Tidak Cocok')
        ->assertDontSee('202611260003')
        ->set('search', 'Pasien Farmasi')
        ->assertSee('202611260003');
});

test('pharmacy detail lists each medicine and compounded ingredient from the filtered prescription', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $db = DB::connection('khanza');
    $db->table('databarang')->insert([
        ['kode_brng' => 'A1', 'nama_brng' => 'Obat biasa'],
        ['kode_brng' => 'A2', 'nama_brng' => 'Bahan racikan'],
        ['kode_brng' => 'A3', 'nama_brng' => 'Obat rawat jalan'],
    ]);
    $db->table('resep_dokter')->insert([
        ['no_resep' => '202611260002', 'kode_brng' => 'A1', 'aturan_pakai' => 'Aturan biasa'],
        ['no_resep' => '202611260001', 'kode_brng' => 'A3', 'aturan_pakai' => 'Aturan rawat jalan'],
    ]);
    $db->table('resep_dokter_racikan')->insert([
        'no_resep' => '202611260002', 'no_racik' => '1', 'nama_racik' => 'Racikan uji', 'aturan_pakai' => 'Aturan racikan',
    ]);
    $db->table('resep_dokter_racikan_detail')->insert(['no_resep' => '202611260002', 'no_racik' => '1', 'kode_brng' => 'A2']);
    $db->table('reg_periksa')->insert(['no_rawat' => 'RW2', 'no_rkm_medis' => '000001', 'kd_poli' => 'P01', 'kd_pj' => 'PJ1']);
    $db->table('resep_obat')->insert([
        'no_resep' => '202611260004', 'no_rawat' => 'RW2', 'kd_dokter' => 'D01', 'status' => 'ranap',
        'tgl_peresepan' => '2026-11-26', 'jam_peresepan' => '07:00:00',
    ]);
    $db->table('resep_dokter')->insert(['no_resep' => '202611260004', 'kode_brng' => 'A1', 'aturan_pakai' => 'Aturan kunjungan kedua']);

    Livewire::test('farmasi.prescriptions', ['section' => 'daftar', 'careType' => 'ranap'])
        ->set('selectedRecipes', ['202611260002'])
        ->call('showTab', 'detail')
        ->assertSet('selectedRecipes', [])
        ->assertSeeInOrder(['No. Rawat RW2', 'Aturan kunjungan kedua', 'No. Rawat RW1', 'Aturan biasa', 'Aturan racikan'])
        ->assertSee('No. Rawat RW1')
        ->assertSee('Obat biasa')
        ->assertSee('Aturan biasa')
        ->assertSee('Bahan racikan')
        ->assertSee('Aturan racikan')
        ->assertDontSee('Obat rawat jalan')
        ->assertDontSee('Pilih resep 202611260002');
});

test('the prescription number page looks up an exact number and requires pharmacy access', function () {
    $this->get(route('farmasi.nomor-resep'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create());

    Livewire::test('farmasi.prescriptions', ['section' => 'nomor'])
        ->set('search', '202611260001')
        ->assertSee('Akun Anda tidak memiliki hak akses')
        ->assertDontSee('Pasien Farmasi Uji');

    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Livewire::test('farmasi.prescriptions', ['section' => 'nomor'])
        ->assertSee('Masukkan No. Resep untuk melihat hasil.')
        ->set('search', '20261126')
        ->assertDontSee('Pasien Farmasi Uji')
        ->set('search', '202611260002')
        ->assertSee('Pasien Farmasi Uji');
});
