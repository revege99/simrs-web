<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

afterEach(function () {
    DB::purge('khanza');
});

test('the doctor master saves a doctor and confirms prefix changes without exposing stored iCare passwords', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    foreach ([
        'dokter' => 'kd_dokter nm_dokter jk tmp_lahir tgl_lahir gol_drh agama almt_tgl no_telp email stts_nikah kd_sps alumni no_ijn_praktek status user_key pass_icare',
        'pegawai' => 'nik nama jk tmp_lahir tgl_lahir alamat',
        'spesialis' => 'kd_sps nm_sps',
        'maping_dokter_kode' => 'kd_dokter kode_prefix',
        'petugas' => 'nip nama jk tmp_lahir tgl_lahir gol_darah agama alamat no_telp email stts_nikah kd_jbtn status',
        'jabatan' => 'kd_jbtn nm_jbtn',
    ] as $name => $columns) {
        Schema::connection('khanza')->create($name, function (Blueprint $table) use ($columns, $name): void {
            foreach (explode(' ', $columns) as $column) {
                $table->string($column)->nullable();
            }
            if (in_array($name, ['dokter', 'maping_dokter_kode'], true)) {
                $table->primary('kd_dokter');
            }
        });
    }
    $db = DB::connection('khanza');
    $db->table('pegawai')->insert([
        'nik' => 'D01', 'nama' => 'Dokter Uji', 'jk' => 'Wanita',
        'tmp_lahir' => 'Medan', 'tgl_lahir' => '1985-04-10', 'alamat' => 'Alamat Uji',
    ]);
    $db->table('spesialis')->insert(['kd_sps' => 'UM', 'nm_sps' => 'Umum']);
    $this->get(route('menu.show', 'dokter'))->assertOk()->assertSee('Form Dokter')->assertSee('Cari dokter');
    $page = Livewire::test('menu.doctors')
        ->call('openEmployeePicker')->assertSee('Cari NIK atau nama pegawai')
        ->set('employeeSearch', 'tidak ditemukan')->assertSee('Pegawai tidak ditemukan.')
        ->set('employeeSearch', 'D01')->assertSee('Dokter Uji')
        ->call('pickEmployee', 'D01')->assertSet('form.kd_dokter', 'D01')->assertSet('form.nm_dokter', 'Dokter Uji')
        ->assertSet('form.jk', 'P')->assertSet('form.tmp_lahir', 'Medan')
        ->assertSet('form.tgl_lahir', '1985-04-10')->assertSet('form.almt_tgl', 'Alamat Uji')
        ->set('form.kd_sps', 'UM')->set('form.kode_prefix', 'UJI')->set('form.pass_icare', 'fixture-password')
        ->call('save')->assertSet('selected', 'D01')->assertDontSee('fixture-password', escape: false);
    $this->assertDatabaseHas('dokter', [
        'kd_dokter' => 'D01', 'status' => '1', 'jk' => 'P',
        'tmp_lahir' => 'Medan', 'tgl_lahir' => '1985-04-10', 'almt_tgl' => 'Alamat Uji',
    ], 'khanza');
    $this->assertDatabaseHas('maping_dokter_kode', ['kd_dokter' => 'D01', 'kode_prefix' => 'UJI'], 'khanza');
    $page->call('pickDoctor', 'D01')->assertSet('form.kode_prefix', 'UJI')
        ->set('form.kode_prefix', 'DR')->call('confirmReplace')->assertSee('Konfirmasi perubahan dokter');
    expect($db->table('maping_dokter_kode')->value('kode_prefix'))->toBe('UJI');
    $page->call('replace')->assertSet('form.kode_prefix', 'DR')->assertDontSee('fixture-password', escape: false);
    $this->assertDatabaseHas('maping_dokter_kode', ['kd_dokter' => 'D01', 'kode_prefix' => 'DR'], 'khanza');
    $this->assertDatabaseHas('dokter', ['kd_dokter' => 'D01', 'pass_icare' => 'fixture-password'], 'khanza');
    $page->set('checked', ['D01'])->call('confirmDelete')->assertSee('Hapus 1 dokter yang dicentang?');
    $this->assertDatabaseCount('dokter', 1, 'khanza');
    $page->call('deleteSelected')->assertHasNoErrors();
    $this->assertDatabaseCount('dokter', 0, 'khanza');
    $this->assertDatabaseCount('maping_dokter_kode', 0, 'khanza');

    $db->table('jabatan')->insert(['kd_jbtn' => 'J01', 'nm_jbtn' => 'Perawat']);
    $this->get(route('menu.show', 'petugas'))->assertOk()->assertSee('Form Petugas')->assertSee('Jabatan')->assertDontSee('Password iCare');
    $officer = Livewire::test('menu.doctors', ['menu' => 'petugas'])
        ->call('openEmployeePicker')->call('pickEmployee', 'D01')
        ->assertSet('form.jk', 'P')->assertSet('form.almt_tgl', 'Alamat Uji')
        ->set('form.kd_sps', 'J01')->call('save')->assertSet('selected', 'D01');
    $this->assertDatabaseHas('petugas', ['nip' => 'D01', 'kd_jbtn' => 'J01', 'alamat' => 'Alamat Uji', 'status' => '1'], 'khanza');
    $officer->set('form.no_telp', '081234567890')->call('confirmReplace')->assertSee('Konfirmasi perubahan petugas')
        ->call('replace');
    $this->assertDatabaseHas('petugas', ['nip' => 'D01', 'no_telp' => '081234567890'], 'khanza');
    $officer->set('checked', ['D01'])->call('confirmDelete')->call('deleteSelected')->assertHasNoErrors();
    $this->assertDatabaseCount('petugas', 0, 'khanza');
    $this->assertDatabaseCount('pegawai', 1, 'khanza');
});

test('the employee master saves input and opens a selected employee from the data tab', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $input = [
        'nik' => 'P01', 'nama' => 'Pegawai Uji', 'jk' => 'Pria', 'jbtn' => 'Petugas',
        'jnj_jabatan' => 'REF', 'kode_kelompok' => 'REF', 'kode_resiko' => 'REF', 'kode_emergency' => 'REF',
        'departemen' => 'REF', 'bidang' => 'REF', 'stts_wp' => 'REF', 'stts_kerja' => 'REF', 'npwp' => '1',
        'pendidikan' => 'REF', 'gapok' => 0, 'tmp_lahir' => 'Medan', 'tgl_lahir' => '1990-01-01', 'alamat' => 'Alamat Uji',
        'kota' => 'Medan', 'mulai_kerja' => '2026-01-01', 'ms_kerja' => 'PT', 'indexins' => 'REF', 'bpd' => 'REF',
        'rekening' => '1', 'stts_aktif' => 'AKTIF', 'wajibmasuk' => 20, 'pengurang' => 0,
        'indek' => 0, 'mulai_kontrak' => null, 'cuti_diambil' => 0, 'dankes' => 0, 'no_ktp' => '1',
    ];
    $schema = Schema::connection('khanza');
    $db = DB::connection('khanza');
    $schema->create('pegawai', function (Blueprint $table) use ($input): void {
        foreach (array_keys($input) as $column) {
            $table->string($column)->nullable();
        }
        $table->primary('nik');
    });
    foreach ([
        'pendidikan' => 'tingkat', 'jnj_jabatan' => 'kode', 'kelompok_jabatan' => 'kode_kelompok',
        'resiko_kerja' => 'kode_resiko', 'emergency_index' => 'kode_emergency', 'departemen' => 'dep_id',
        'bidang' => 'nama', 'stts_kerja' => 'stts', 'stts_wp' => 'stts', 'bank' => 'namabank',
    ] as $name => $key) {
        $schema->create($name, fn (Blueprint $table) => $table->string($key));
        $db->table($name)->insert([$key => 'REF']);
    }
    $this->get(route('menu.show', 'pegawai'))->assertOk()->assertSee('Nama Pegawai')->assertSee('Penggajian');
    Livewire::test('menu.employees')->set('form', $input)->call('saveEmployee')->assertSet('selected', 'P01')
        ->set('tab', 'data')->assertSee('Pegawai Uji')->call('selectEmployee', 'P01')
        ->assertSet('tab', 'input')->assertSet('form.nama', 'Pegawai Uji');
    $this->assertDatabaseHas('pegawai', ['nik' => 'P01', 'nama' => 'Pegawai Uji'], 'khanza');
});

test('medicine master creates active items and applies edits only after confirmation', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $schema = Schema::connection('khanza');
    $schema->create('databarang', function (Blueprint $table): void {
        $table->string('kode_brng')->primary();
        $table->string('status');
        foreach (['nama_brng', 'letak_barang', 'expire', 'kode_satbesar', 'kode_sat', 'kdjns', 'kode_industri', 'kode_kategori', 'kode_golongan',
            'dasar', 'isi', 'kapasitas', 'h_beli', 'ralan', 'beliluar', 'jualbebas', 'karyawan', 'stokminimal', 'kelas1', 'kelas2', 'kelas3', 'utama', 'vip', 'vvip'] as $column) {
            $table->string($column)->nullable();
        }
    });
    $schema->create('kodesatuan', function (Blueprint $table): void {
        $table->string('kode_sat')->primary();
        $table->string('satuan');
    });
    $db = DB::connection('khanza');
    $db->table('kodesatuan')->insert(['kode_sat' => 'BOX', 'satuan' => 'Kotak']);
    $item = ['kode_brng' => 'B01', 'nama_brng' => 'Barang Uji', 'kode_satbesar' => 'BOX', 'dasar' => 1000, 'isi' => 1, 'kapasitas' => 0];
    $page = Livewire::test('menu.workspace', ['menu' => 'obat-alkes-bhp']);
    $page->call('submitMedicine', array_replace($item, ['kode_satbesar' => 'LAIN']), false);
    expect($db->table('databarang')->count())->toBe(0);
    $page->call('submitMedicine', $item + ['status' => '0'], false)->assertSee('Barang Uji');
    expect($db->table('databarang')->value('status'))->toBe('1');

    $changed = array_replace($item, ['nama_brng' => 'Nama Baru']);
    $page->call('submitMedicine', $changed, false)
        ->call('submitMedicine', $changed, true)->assertSee('Konfirmasi perubahan barang');
    expect($db->table('databarang')->value('nama_brng'))->toBe('Barang Uji');
    $page->call('cancelMedicineReplace')->call('replaceMedicine');
    expect($db->table('databarang')->value('nama_brng'))->toBe('Barang Uji');
    $page->call('submitMedicine', $changed, true)->call('replaceMedicine')->assertSee('Nama Baru');
    expect($db->table('databarang')->value('nama_brng'))->toBe('Nama Baru');
});

test('the Home directory and module routes follow existing Khanza permissions', function () {
    config(['simrs.khanza_auth.identifier_key' => 'fixture-key']);
    $db = DB::connection('khanza');
    $db->getPdo()->sqliteCreateFunction('AES_ENCRYPT', fn (string $value, string $key) => $key.':'.$value, 2);
    $schema = Schema::connection('khanza');
    $schema->create('user', function (Blueprint $table): void {
        $table->string('id_user');
        foreach (array_unique(array_filter(array_column(config('simrs.additional_menus'), 'permission'))) as $permission) {
            $table->string($permission)->default('false');
        }
    });
    $db->table('user')->insert(['id_user' => 'fixture-key:D01', 'dokter' => 'true']);

    $doctorUrl = route('menu.show', 'dokter');
    $usersUrl = route('menu.show', 'user');
    $this->get($doctorUrl)->assertRedirect(route('login'));
    $this->get(route('dashboard.wallpaper'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['khanza_identity' => 'fixture', 'khanza_doctor_code' => 'D01']))
        ->get(route('dashboard'))
        ->assertSee('Cari menu')
        ->assertSee($doctorUrl)
        ->assertDontSee($usersUrl);
    $this->get($usersUrl)->assertForbidden();
    $this->get(route('menu.show', 'penerimaan-obat'))->assertForbidden();
    $this->get(route('menu.show', 'setting'))->assertForbidden();
    $this->get($doctorUrl)->assertOk();

    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->get(route('dashboard'))
        ->assertSee($usersUrl)
        ->assertSee(route('menu.show', 'setting'))
        ->assertSee(route('menu.show', 'monitoring'));
    $this->get(route('menu.show', 'monitoring'))->assertOk()->assertSee('Monitoring Bridging PCare');
});

test('medicine receipt shows active items with purchase and retail units from the cached catalog', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $schema = Schema::connection('khanza');
    foreach ([
        'databarang' => ['kode_brng', 'nama_brng', 'kode_sat', 'kode_satbesar', 'h_beli', 'isi', 'expire', 'status'],
        'kodesatuan' => ['kode_sat', 'satuan'],
        'datasuplier' => ['kode_suplier', 'nama_suplier'],
        'petugas' => ['nip', 'nama', 'status'],
        'bangsal' => ['kd_bangsal', 'nm_bangsal', 'status'],
    ] as $tableName => $columns) {
        $schema->create($tableName, function (Blueprint $table) use ($columns): void {
            foreach ($columns as $column) {
                $table->string($column);
            }
        });
    }

    $db = DB::connection('khanza');
    $db->table('kodesatuan')->insert([
        ['kode_sat' => 'TAB', 'satuan' => 'Tablet Uji'],
        ['kode_sat' => 'BOX', 'satuan' => 'Kotak Uji'],
    ]);
    $item = ['kode_brng' => 'O1', 'nama_brng' => 'Obat Uji', 'kode_sat' => 'TAB', 'kode_satbesar' => 'BOX', 'h_beli' => 500, 'isi' => 12, 'expire' => '2028-01-01', 'status' => '1'];
    $db->table('databarang')->insert([$item, array_replace($item, ['kode_brng' => 'O2', 'nama_brng' => 'Obat Nonaktif', 'status' => '0'])]);
    $db->table('datasuplier')->insert(['kode_suplier' => 'S1', 'nama_suplier' => 'Supplier Uji']);

    $url = route('menu.show', 'penerimaan-obat');
    $this->get($url)->assertOk()->assertSee('Obat Uji')->assertSee('Tablet Uji')->assertSee('Kotak Uji')
        ->assertSee('Supplier Uji')->assertDontSee('Obat Nonaktif');

    $db->table('databarang')->where('kode_brng', 'O1')->update(['nama_brng' => 'Nama Diubah']);
    $this->get($url)->assertSee('Obat Uji')->assertDontSee('Nama Diubah');

    Livewire::test('menu.medicine-receipt')
        ->call('refreshMedicines')
        ->assertDispatched('receipt-catalog-refreshed', fn ($event, $payload) => $payload['items'][0]['name'] === 'Nama Diubah');
    $this->get($url)->assertSee('Nama Diubah');
});

test('admins can update facility images and Home serves the saved wallpaper', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Schema::connection('khanza')->create('setting', function (Blueprint $table): void {
        $table->string('nama_instansi')->primary();
        foreach (['alamat_instansi', 'kabupaten', 'propinsi', 'kontak', 'email', 'nama_yayasan'] as $column) {
            $table->string($column)->nullable();
        }
        $table->binary('logo')->nullable();
        $table->binary('wallpaper')->nullable();
        $table->string('kode_ppk')->default('FIXTURE');
    });
    $settings = DB::connection('khanza')->table('setting');
    $settings->insert([['nama_instansi' => 'RS Uji'], ['nama_instansi' => 'RS Lain']]);
    $this->get(route('menu.show', 'setting'))->assertOk()->assertSee('Data Setting');
    $this->get(route('dashboard.wallpaper'))->assertNoContent();
    $this->get(route('dashboard'))->assertSee(route('dashboard.wallpaper', absolute: false));
    $this->withServerVariables([
        'SCRIPT_NAME' => '/simrs-web/public/index.php',
        'SCRIPT_FILENAME' => 'C:/laragon/www/simrs-web/public/index.php',
    ])
        ->get('/simrs-web/public/dashboard')
        ->assertSee("background-image: url('/simrs-web/public/dashboard/wallpaper')", escape: false);

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLttAAAAABJRU5ErkJggg==');
    Livewire::test('menu.facility-settings')
        ->call('selectSetting', 'RS Uji')
        ->assertSet('form.nama_instansi', 'RS Uji')
        ->set('logo', UploadedFile::fake()->createWithContent('bukan-logo.txt', 'bukan gambar'))
        ->call('save')
        ->assertHasErrors(['logo'])
        ->set('form.nama_instansi', 'RS Uji Baru')
        ->set('logo', UploadedFile::fake()->createWithContent('logo.png', $png))
        ->set('wallpaper', UploadedFile::fake()->createWithContent('wallpaper.png', $png))
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('selectedName', 'RS Uji Baru')
        ->assertSee('data:image/png;base64,', escape: false)
        ->set('form.kontak', 'Kontak baru')
        ->call('save')
        ->assertHasNoErrors();

    $saved = (clone $settings)->where('nama_instansi', 'RS Uji Baru')->first();
    expect($saved->logo)->toBe($png)
        ->and($saved->wallpaper)->toBe($png)
        ->and($saved->kontak)->toBe('Kontak baru')
        ->and($saved->kode_ppk)->toBe('FIXTURE')
        ->and((clone $settings)->where('nama_instansi', 'RS Lain')->exists())->toBeTrue();

    $response = $this->get(route('dashboard.wallpaper'))->assertOk()->assertHeader('Content-Type', 'image/png');
    expect($response->getContent())->toBe($png);
});

test('the medicine master displays Khanza data and supports filtering', function () {
    config(['cache.default' => 'database']);
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Schema::connection('khanza')->create('databarang', function (Blueprint $table): void {
        foreach (['kode_brng', 'nama_brng', 'kode_sat', 'kdjns', 'stokminimal', 'status'] as $column) {
            $table->string($column);
        }
    });
    DB::connection('khanza')->table('databarang')->insert([
        ['kode_brng' => 'O1', 'nama_brng' => 'Obat Simulasi', 'kode_sat' => 'TAB', 'kdjns' => 'OB', 'stokminimal' => '4', 'status' => '1'],
        ['kode_brng' => 'A1', 'nama_brng' => 'Alkes Simulasi', 'kode_sat' => 'PCS', 'kdjns' => 'AL', 'stokminimal' => '8', 'status' => '1'],
    ]);

    $page = Livewire::test('menu.workspace', ['menu' => 'obat-alkes-bhp'])
        ->assertSee('Obat Simulasi')
        ->assertSee('Alkes Simulasi')
        ->assertSee('form="medicine-master-form"', escape: false)
        ->assertSee('Segarkan katalog barang')
        ->call('selectMedicine', 'O1')
        ->assertDispatched('medicine-picked', fields: [
            'kode_brng' => 'O1', 'nama_brng' => 'Obat Simulasi', 'kode_sat' => 'TAB', 'kdjns' => 'OB', 'stokminimal' => '4', 'status' => '1',
        ])
        ->set('search', 'Alkes')
        ->assertSee('Alkes Simulasi')
        ->assertDontSee('Obat Simulasi');

    DB::connection('khanza')->table('databarang')->where('kode_brng', 'A1')->update(['nama_brng' => 'Nama baru']);
    $page->call('$refresh')->assertSee('Alkes Simulasi');
});

test('the medicine list loads more cached rows as the scroll reaches the end', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Schema::connection('khanza')->create('databarang', function (Blueprint $table): void {
        foreach (['kode_brng', 'nama_brng', 'kode_sat', 'kdjns', 'stokminimal', 'status'] as $column) {
            $table->string($column);
        }
    });
    DB::connection('khanza')->table('databarang')->insert(array_map(fn (int $number): array => [
        'kode_brng' => sprintf('O%03d', $number), 'nama_brng' => 'Barang Uji '.$number,
        'kode_sat' => 'TAB', 'kdjns' => 'OB', 'stokminimal' => '4', 'status' => '1',
    ], range(1, 81)));

    Livewire::test('menu.workspace', ['menu' => 'obat-alkes-bhp'])
        ->assertDontSee('Barang Uji 81')
        ->assertSee('wire:intersect.once="loadMoreMedicines"', escape: false)
        ->call('loadMoreMedicines')
        ->assertSee('Barang Uji 81')
        ->set('search', 'Barang Uji 81')
        ->assertSet('medicineLimit', 80);
});
