<?php

use App\Actions\ReadOutpatientBilling;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    $schema = Schema::connection('khanza');
    $tables = [
        'reg_periksa' => ['no_rawat', 'no_rkm_medis', 'kd_dokter', 'kd_poli', 'kd_pj', 'status_lanjut', 'status_bayar', 'tgl_registrasi', 'jam_reg', 'biaya_reg', 'stts', 'almt_pj'],
        'pasien' => ['no_rkm_medis', 'nm_pasien'], 'dokter' => ['kd_dokter', 'nm_dokter'], 'poliklinik' => ['kd_poli', 'nm_poli'],
        'penjab' => ['kd_pj', 'png_jawab'], 'billing' => ['noindex', 'no_rawat', 'tgl_byr', 'pemisah', 'no', 'nm_perawatan', 'biaya', 'jumlah', 'tambahan', 'totalbiaya', 'status'],
        'akun_bayar' => ['nama_bayar', 'ppn', 'kd_rek'], 'akun_piutang' => ['nama_bayar', 'kd_rek', 'kd_pj'],
        'nota_jalan' => ['no_rawat', 'no_nota', 'tanggal', 'jam'], 'detail_nota_jalan' => ['no_rawat', 'nama_bayar', 'besarppn', 'besar_bayar'],
        'detail_piutang_pasien' => ['no_rawat', 'nama_bayar', 'kd_pj', 'totalpiutang', 'sisapiutang', 'tgltempo'],
        'resep_obat' => ['no_rawat', 'no_resep', 'tgl_peresepan', 'jam_peresepan', 'kd_dokter', 'tgl_perawatan', 'status'],
        'user' => ['id_user', 'billing_ralan'],
    ];
    foreach (['permintaan_lab', 'permintaan_labpa', 'permintaan_labmb', 'permintaan_radiologi'] as $table) {
        $tables[$table] = ['no_rawat', 'noorder', 'tgl_permintaan', 'jam_permintaan', 'tgl_hasil', 'dokter_perujuk', 'status'];
    }
    foreach ($tables as $table => $fields) {
        $schema->create($table, function (Blueprint $table) use ($fields): void {
            foreach ($fields as $field) {
                $table->string($field)->nullable();
            }
        });
    }
    $db = DB::connection('khanza');
    $db->getPdo()->sqliteCreateFunction('AES_ENCRYPT', fn (string $value, string $key): string => $key.':'.$value, 2);
    config(['simrs.khanza_auth.identifier_key' => 'fixture']);
    $db->table('user')->insert([['id_user' => 'fixture:D01', 'billing_ralan' => 'true'], ['id_user' => 'fixture:D02', 'billing_ralan' => 'true']]);
    $db->table('reg_periksa')->insert([
        'no_rawat' => '2026/11/27/000001', 'no_rkm_medis' => 'RM001', 'kd_dokter' => 'D01', 'kd_poli' => 'U01',
        'kd_pj' => 'BPJ', 'status_lanjut' => 'Ralan', 'status_bayar' => 'Sudah Bayar', 'tgl_registrasi' => '2026-11-27', 'jam_reg' => '08:00:00',
        'biaya_reg' => 25000,
    ]);
    $db->table('pasien')->insert(['no_rkm_medis' => 'RM001', 'nm_pasien' => 'Pasien Uji']);
    $db->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Uji']);
    $db->table('billing')->insert([
        ['no_rawat' => '2026/11/27/000001', 'noindex' => '1', 'nm_perawatan' => 'Pemeriksaan tersimpan', 'biaya' => '50000', 'jumlah' => '2', 'totalbiaya' => '100000', 'status' => 'Ralan Dokter'],
        ['no_rawat' => '2026/11/27/000001', 'noindex' => '2', 'nm_perawatan' => 'Potongan uji', 'biaya' => '5000', 'jumlah' => '1', 'totalbiaya' => '-5000', 'status' => 'Potongan'],
    ]);
    $db->table('akun_bayar')->insert(['nama_bayar' => 'TRANSFER UJI', 'ppn' => 1]);
    $db->table('akun_piutang')->insert(['nama_bayar' => 'ASURANSI UJI']);
    $db->table('nota_jalan')->insert(['no_rawat' => '2026/11/27/000001', 'no_nota' => 'NOTA-001']);
    $db->table('detail_nota_jalan')->insert(['no_rawat' => '2026/11/27/000001', 'nama_bayar' => 'TUNAI UJI', 'besar_bayar' => '45000']);
    $db->table('detail_piutang_pasien')->insert(['no_rawat' => '2026/11/27/000001', 'nama_bayar' => 'PIUTANG UJI', 'sisapiutang' => '50000']);
    $db->table('permintaan_lab')->insert(['no_rawat' => '2026/11/27/000001', 'noorder' => 'LAB-001', 'tgl_hasil' => '2026-11-27', 'status' => 'Ralan']);
    $db->table('permintaan_radiologi')->insert(['no_rawat' => '2026/11/27/000001', 'noorder' => 'RAD-001', 'tgl_hasil' => '0000-00-00', 'status' => 'Ralan']);
    $db->table('resep_obat')->insert(['no_rawat' => '2026/11/27/000001', 'no_resep' => 'RX-001', 'tgl_peresepan' => '2026-11-27', 'tgl_perawatan' => '0000-00-00', 'status' => 'Ralan']);
});

afterEach(function (): void {
    DB::purge('khanza');
});

function outpatientBillingUrl(string $tab): string
{
    return route('rawat-jalan.billing', ['tab' => $tab, 'visit' => '2026/11/27/000001']);
}

test('billing tabs display the selected visit charges, payment entries and request statuses', function (): void {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $this->get(outpatientBillingUrl('tagihan'))->assertOk()->assertSee('Pasien Uji')
        ->assertSee('Billing tersimpan di Khanza')->assertSee('Pemeriksaan tersimpan')->assertSee('Rp 95.000,00');
    $this->get(outpatientBillingUrl('pembayaran'))->assertOk()->assertSee('NOTA-001')
        ->assertSee('TUNAI UJI')->assertSee('Rp 45.000,00')->assertSee('PIUTANG UJI')
        ->assertSee('TRANSFER UJI')->assertSee('ASURANSI UJI')->assertSee('Tagihan + PPN')
        ->assertSeeInOrder(['Status Permintaan', 'Tindakan Billing Rawat Jalan', 'Simpan', 'Nota', 'Hapus', 'Keluar']);
    $this->get(outpatientBillingUrl('permintaan'))->assertOk()->assertSee('LAB-001')->assertSee('RAD-001')
        ->assertSee('RX-001')->assertSee('Belum Terlayani')->assertSee('Sudah Terlayani');
});

test('the billing route requires Khanza permission and restricts doctors to their own visits', function (): void {
    $url = outpatientBillingUrl('tagihan');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->create(['khanza_identity' => 'identity-d02', 'khanza_doctor_code' => 'D02']))
        ->get($url)->assertNotFound();
    $this->actingAs(User::factory()->create(['khanza_identity' => 'identity-d01', 'khanza_doctor_code' => 'D01']))
        ->get($url)->assertOk();
});
function prepareOutpatientDraft(): void
{
    $db = DB::connection('khanza');
    $schema = Schema::connection('khanza');
    $db->table('billing')->delete();
    $db->table('reg_periksa')->update(['status_bayar' => 'Belum Bayar', 'stts' => 'Sudah']);
    $db->table('nota_jalan')->delete();
    $db->table('detail_nota_jalan')->delete();
    $db->table('detail_piutang_pasien')->delete();
    $operationCosts = (new ReflectionClass(ReadOutpatientBilling::class))->getConstant('OPERATION_COSTS');
    $tables = [
        'temporary_tambahan_potongan' => ['no_rawat', 'status', 'nama_tambahan', 'biaya'],
        'jns_perawatan' => ['kd_jenis_prw', 'nm_perawatan'],
        'jns_perawatan_lab' => ['kd_jenis_prw', 'nm_perawatan'],
        'jns_perawatan_radiologi' => ['kd_jenis_prw', 'nm_perawatan'],
        'detail_periksa_lab' => ['no_rawat', 'kd_jenis_prw', 'biaya_item'],
        'tagihan_obat_langsung' => ['no_rawat', 'besar_tagihan'],
        'detail_pemberian_obat' => ['no_rawat', 'kode_brng', 'jml', 'total', 'embalase', 'tuslah'],
        'databarang' => ['kode_brng', 'nama_brng'], 'set_nota' => ['tampilkan_ppnobat_ralan'],
        'operasi' => ['no_rawat', 'kode_paket', ...$operationCosts],
        'paket_operasi' => ['kode_paket', 'nm_perawatan'],
        'beri_obat_operasi' => ['no_rawat', 'kd_obat', 'hargasatuan', 'jumlah'],
        'obatbhp_ok' => ['kd_obat', 'nm_obat'],
        'tambahan_biaya' => ['no_rawat', 'nama_biaya', 'besar_biaya'],
        'pengurangan_biaya' => ['no_rawat', 'nama_pengurangan', 'besar_pengurangan'],
    ];
    foreach (['rawat_jl_dr', 'rawat_jl_drpr', 'rawat_jl_pr', 'periksa_lab', 'periksa_radiologi'] as $table) {
        $tables[$table] = ['no_rawat', 'kd_jenis_prw', str_starts_with($table, 'periksa_') ? 'biaya' : 'biaya_rawat'];
    }
    foreach ($tables as $table => $columns) {
        $schema->create($table, function (Blueprint $table) use ($columns): void {
            foreach ($columns as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    $number = '2026/11/27/000001';
    $db->table('jns_perawatan')->insert(['kd_jenis_prw' => 'T-01', 'nm_perawatan' => 'Tindakan belum ditagihkan']);
    $db->table('rawat_jl_dr')->insert(['no_rawat' => $number, 'kd_jenis_prw' => 'T-01', 'biaya_rawat' => 40000]);
    $db->table('temporary_tambahan_potongan')->insert(['no_rawat' => $number, 'status' => 'Ralan Dokter', 'nama_tambahan' => 'Tindakan belum ditagihkan', 'biaya' => 5000]);
    $db->table('pengurangan_biaya')->insert(['no_rawat' => $number, 'nama_pengurangan' => 'Diskon', 'besar_pengurangan' => 10000]);
}

test('unposted billing calculates actual service costs and adjustments without saving a bill', function (): void {
    prepareOutpatientDraft();
    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->get(outpatientBillingUrl('tagihan'))->assertOk()->assertSee('Estimasi tagihan')
        ->assertSee('Tindakan belum ditagihkan')->assertSee('Rp 60.000,00');
    $this->assertDatabaseCount('billing', 0, 'khanza');
});

test('unposted payments load Khanza accounts and accept local estimates without creating payment rows', function (): void {
    prepareOutpatientDraft();
    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->get(outpatientBillingUrl('pembayaran'))->assertOk()->assertSee('Bayar TRANSFER UJI')
        ->assertSee('Piutang ASURANSI UJI')->assertSee('Kekurangan');
    $this->assertDatabaseCount('detail_nota_jalan', 0, 'khanza');
});

function prepareOutpatientPaymentLedger(): void
{
    prepareOutpatientDraft();
    $db = DB::connection('khanza');
    $schema = $db->getSchemaBuilder();
    $tables = [
        'piutang_pasien' => ['no_rawat', 'tgl_piutang', 'no_rkm_medis', 'status', 'totalpiutang', 'uangmuka', 'sisapiutang', 'tgltempo'],
        'tagihan_sadewa' => ['no_nota', 'no_rkm_medis', 'nama_pasien', 'alamat', 'tgl_bayar', 'jenis_bayar', 'jumlah_tagihan', 'jumlah_bayar', 'status', 'petugas'],
        'jurnal' => ['no_jurnal', 'no_bukti', 'tgl_jurnal', 'jam_jurnal', 'jenis', 'keterangan'],
        'detailjurnal' => ['no_jurnal', 'kd_rek', 'debet', 'kredit'],
        'rekening' => ['kd_rek'],
        'set_akun_ralan' => ['Registrasi_Ralan', 'Suspen_Piutang_Tindakan_Ralan', 'Potongan_Ralan'],
        'set_akun_bankbri' => ['kd_rek'],
    ];
    foreach ($tables as $table => $fields) {
        $schema->create($table, function (Blueprint $table) use ($fields): void {
            foreach ($fields as $field) {
                $table->string($field)->nullable();
            }
        });
    }
    $db->table('set_akun_ralan')->insert([
        'Registrasi_Ralan' => 'REG', 'Suspen_Piutang_Tindakan_Ralan' => 'SUSP', 'Potongan_Ralan' => 'DISC',
    ]);
    $db->table('rekening')->insert(array_map(fn (string $account): array => ['kd_rek' => $account], ['REG', 'SUSP', 'DISC', 'CASH', 'DEBT']));
    $db->table('akun_bayar')->where('nama_bayar', 'TRANSFER UJI')->update(['kd_rek' => 'CASH']);
    $db->table('akun_piutang')->where('nama_bayar', 'ASURANSI UJI')->update(['kd_rek' => 'DEBT', 'kd_pj' => 'BPJ']);
}

function outpatientPaymentInput(float $pay, array $receivables = []): array
{
    $billing = app(ReadOutpatientBilling::class);
    $data = $billing->payments($billing->visit('2026/11/27/000001', null), null);

    return [
        'version' => $data['version'], 'categories' => array_keys($data['categoryAmounts']),
        'payments' => [['name' => 'TRANSFER UJI', 'amount' => $pay]], 'receivables' => $receivables,
    ];
}

test('saving payment posts the receipt, balanced journal and accepted single account change only once', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 27)->setTime(10, 0));
    prepareOutpatientPaymentLedger();
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $input = outpatientPaymentInput(70000);
    $page = Livewire::test('rawat-jalan.billing', ['visitNumber' => '2026/11/27/000001', 'tab' => 'pembayaran'])
        ->call('savePayment', $input)->assertSee('2026/11/27/RJ0001')->assertSee('Sudah Bayar');
    $this->assertDatabaseHas('detail_nota_jalan', ['no_rawat' => '2026/11/27/000001', 'nama_bayar' => 'TRANSFER UJI', 'besar_bayar' => 60000, 'besarppn' => 600], 'khanza');
    $this->assertDatabaseHas('detailjurnal', ['kd_rek' => 'CASH', 'debet' => 60000], 'khanza');
    $this->assertDatabaseHas('detailjurnal', ['kd_rek' => 'SUSP', 'kredit' => 45000], 'khanza');
    $this->assertDatabaseHas('detailjurnal', ['kd_rek' => 'DISC', 'debet' => 10000], 'khanza');
    $this->assertDatabaseHas('tagihan_sadewa', ['no_nota' => '2026/11/27/000001', 'status' => 'Sudah'], 'khanza');
    $this->assertDatabaseCount('temporary_tambahan_potongan', 0, 'khanza');
    $page->call('savePayment', $input);
    $this->assertDatabaseCount('nota_jalan', 1, 'khanza');
    $this->assertDatabaseCount('jurnal', 1, 'khanza');
});

test('mixed cash and receivable must cover the charge and save both ledgers', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 27)->setTime(10, 0));
    prepareOutpatientPaymentLedger();
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $page = Livewire::test('rawat-jalan.billing', ['visitNumber' => '2026/11/27/000001', 'tab' => 'pembayaran']);
    $page->call('savePayment', outpatientPaymentInput(25000, [['name' => 'ASURANSI UJI', 'amount' => 30000, 'due' => '2026-12-01']]));
    $this->assertDatabaseCount('nota_jalan', 0, 'khanza');
    $page->call('savePayment', outpatientPaymentInput(25000, [['name' => 'ASURANSI UJI', 'amount' => 35000, 'due' => '2026-12-01']]));
    $this->assertDatabaseHas('piutang_pasien', ['totalpiutang' => 60000, 'uangmuka' => 25000, 'sisapiutang' => 35000, 'status' => 'Belum Lunas'], 'khanza');
    $this->assertDatabaseHas('detail_piutang_pasien', ['nama_bayar' => 'ASURANSI UJI', 'kd_pj' => 'BPJ', 'tgltempo' => '2026-12-01'], 'khanza');
    $this->assertDatabaseHas('detailjurnal', ['kd_rek' => 'DEBT', 'debet' => 35000], 'khanza');
    $this->assertDatabaseHas('tagihan_sadewa', ['jenis_bayar' => 'Uang Muka', 'status' => 'Belum'], 'khanza');
});

test('unconfigured journal and integrated bank accounts do not write partial payments', function (): void {
    prepareOutpatientPaymentLedger();
    $db = DB::connection('khanza');
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $page = Livewire::test('rawat-jalan.billing', ['visitNumber' => '2026/11/27/000001', 'tab' => 'pembayaran']);
    $input = outpatientPaymentInput(60000);
    $db->table('set_akun_bankbri')->insert(['kd_rek' => 'CASH']);
    $page->call('savePayment', $input)->assertDispatched('toast-show');
    $this->assertDatabaseCount('detail_nota_jalan', 0, 'khanza');
    $db->table('set_akun_bankbri')->delete();
    $db->table('rekening')->where('kd_rek', 'SUSP')->delete();
    $page->call('savePayment', $input)->assertDispatched('toast-show');
    foreach (['nota_jalan', 'detail_nota_jalan', 'billing', 'jurnal'] as $table) {
        $this->assertDatabaseCount($table, 0, 'khanza');
    }
    $this->assertDatabaseHas('reg_periksa', ['status_bayar' => 'Belum Bayar'], 'khanza');
});
