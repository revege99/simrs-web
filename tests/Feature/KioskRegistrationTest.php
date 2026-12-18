<?php

use App\Actions\BpjsResponseDecoder;
use App\Actions\KioskPatients;
use App\Actions\PcareClient;
use App\Models\User;
use App\Support\BridgingLogDetail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 26)->setTime(9, 0));
    $schema = Schema::connection('khanza');
    $tables = [
        'pasien' => ['no_rkm_medis', 'no_ktp', 'no_peserta', 'tgl_lahir', 'nm_pasien', 'alamat', 'kd_kel', 'kd_kec', 'kd_kab', 'keluarga', 'tgl_daftar'],
        'setting' => ['nama_instansi'],
        'dokter' => ['kd_dokter', 'nm_dokter', 'status'],
        'poliklinik' => ['kd_poli', 'nm_poli', 'status', 'registrasi', 'registrasilama'],
        'maping_poliklinik_pcare' => ['kd_poli_rs', 'kd_poli_pcare', 'nm_poli_pcare'],
        'maping_dokter_kode' => ['kd_dokter', 'kode_prefix'],
        'jadwal' => ['kd_poli', 'kd_dokter', 'hari_kerja', 'jam_mulai', 'jam_selesai'],
        'penjab' => ['kd_pj', 'png_jawab', 'status'],
        'kamar_inap' => ['no_rawat', 'stts_pulang'],
        'kelurahan' => ['kd_kel', 'nm_kel'], 'kecamatan' => ['kd_kec', 'nm_kec'], 'kabupaten' => ['kd_kab', 'nm_kab'],
        'reg_periksa' => ['no_rawat', 'no_reg', 'tgl_registrasi', 'jam_reg', 'kd_dokter', 'no_rkm_medis', 'kd_poli', 'p_jawab',
            'almt_pj', 'hubunganpj', 'biaya_reg', 'stts_daftar', 'kd_pj', 'umurdaftar', 'sttsumur', 'status_poli', 'stts', 'status_lanjut', 'status_bayar'],
    ];
    foreach ($tables as $table => $columns) {
        $schema->create($table, function (Blueprint $table) use ($columns): void {
            foreach ($columns as $column) {
                $table->string($column)->nullable();
            }
        });
    }
    $schema->create('registrasi_prolanis', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->string('peserta_prolanis')->nullable();
        $table->string('peserta_prb')->nullable();
    });
    $schema->create('sumber_antrean', function (Blueprint $table): void {
        $table->string('no_rawat', 17)->primary();
        $table->enum('sumber', ['MJKN', 'Bridging']);
    });
    createKioskPcareTable();
    $migration = require glob(database_path('migrations/*create_kiosk_online_registrations_table.php'))[0];
    DB::usingConnection('khanza', function () use ($migration): void {
        Schema::clearResolvedInstance('db.schema');
        $migration->up();
        $configuration = require glob(database_path('migrations/*create_kiosk_configurations_table.php'))[0];
        $configuration->up();
        Schema::clearResolvedInstance('db.schema');
    });

    $db = DB::connection('khanza');
    $db->table('pasien')->insert(['no_rkm_medis' => '000001', 'no_ktp' => '1111111111111111', 'no_peserta' => '0000000000001',
        'tgl_lahir' => '1980-01-01', 'nm_pasien' => 'Peserta Uji', 'tgl_daftar' => '2025-11-26', 'keluarga' => 'DIRI SENDIRI']);
    $db->table('setting')->insert(['nama_instansi' => 'RS Uji Khanza']);
    $db->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Uji', 'status' => '1']);
    $db->table('poliklinik')->insert(['kd_poli' => 'U01', 'nm_poli' => 'Poli Umum', 'status' => '1', 'registrasi' => '10', 'registrasilama' => '5']);
    $db->table('maping_poliklinik_pcare')->insert(['kd_poli_rs' => 'U01', 'kd_poli_pcare' => '001', 'nm_poli_pcare' => 'Poli PCare Uji']);
    $db->table('maping_dokter_kode')->insert(['kd_dokter' => 'D01', 'kode_prefix' => 'SN']);
    $db->table('jadwal')->insert(['kd_poli' => 'U01', 'kd_dokter' => 'D01', 'hari_kerja' => 'KAMIS', 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00']);
    $db->table('penjab')->insert(['kd_pj' => 'BPJ', 'png_jawab' => 'BPJS', 'status' => '1']);

    foreach (['pcare_url' => 'https://pcare.example.test/pcare-rest', 'consumer_id' => '1234', 'secret_key' => 'secret', 'username' => 'user',
        'password' => 'password', 'application_code' => '095', 'pcare_user_key' => 'key'] as $name => $value) {
        DB::table('bridging_settings')->insert(['name' => $name, 'encrypted_value' => Crypt::encryptString($value), 'updated_at' => now()]);
    }
    $this->partialMock(PcareClient::class)->shouldReceive('kioskParticipant')->with('noka', '0000000000001')->andReturn([
        'nik' => '1111111111111111', 'noka' => '0000000000001', 'nama' => 'Peserta Uji', 'tanggal_lahir' => '1980-01-01',
        'jenis_kelamin' => 'P', 'no_hp' => '', 'aktif' => true, 'fktp_kode' => 'P01', 'fktp_nama' => 'FKTP Uji',
        'peserta_prolanis' => 'DM', 'peserta_prb' => null,
    ]);
    Http::preventStrayRequests();
});

afterEach(function (): void {
    DB::purge('khanza');
});

function kioskLookupData(string $mode = 'online'): array
{
    return ['mode' => $mode, 'jenis' => 'noka', 'nomor' => '0000000000001'];
}

function kioskChoice(): array
{
    return ['kd_poli' => 'U01', 'kd_dokter' => 'D01', 'kd_pj' => 'BPJ'];
}

function createKioskPcareTable(): void
{
    Schema::connection('khanza')->create('pcare_pendaftaran', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        foreach (['no_rkm_medis', 'nm_pasien', 'kdProviderPeserta', 'tglDaftar', 'noKartu', 'kdPoli', 'nmPoli',
            'keluhan', 'kunjSakit', 'sistole', 'diastole', 'beratBadan', 'tinggiBadan', 'respRate', 'lingkar_perut',
            'heartRate', 'rujukBalik', 'kdTkp', 'noUrut', 'status'] as $column) {
            $table->string($column);
        }
    });
}

test('the standalone kiosk opens for guests and verifies a membership identifier without a birth date', function (): void {
    $this->get(route('kiosk.index'))->assertOk()->assertSee('Kunjungan Online')->assertSee('RS Uji Khanza')->assertSee('No. Peserta')->assertDontSee('birth_date');
    $this->postJson(route('kiosk.register'), kioskChoice())->assertUnprocessable();
    $this->postJson(route('kiosk.lookup'), array_replace(kioskLookupData(), ['nomor' => '123']))->assertUnprocessable()
        ->assertDontSee('Peserta Uji');
    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk()->assertJsonPath('participant.nama', 'Peserta Uji')
        ->assertJsonPath('participant.jenis_kelamin', 'Perempuan')->assertJsonMissingPath('selection')
        ->assertJsonPath('participant.fktp_kode', 'P01')->assertJsonMissingPath('participant.tanggal_lahir')->assertDontSee('1980-01-01')
        ->assertJsonPath('participant.nik', '1111111111111111')->assertJsonPath('participant.kartu', '0000000000001');
});

test('kiosk requests stay under the Apache installation path', function (): void {
    $prefix = '/simrs-web/public';
    $server = [
        'SCRIPT_NAME' => $prefix.'/index.php',
        'SCRIPT_FILENAME' => public_path('index.php'),
    ];

    $this->call('GET', $prefix.'/anjungan', server: $server)->assertOk()
        ->assertSee(str_replace('/', '\\/', $prefix.'/anjungan/cek-peserta'), escape: false)
        ->assertSee(str_replace('/', '\\/', $prefix.'/anjungan/pasien/persiapan'), escape: false)
        ->assertSee(str_replace('/', '\\/', $prefix.'/anjungan/wilayah'), escape: false)
        ->assertSee(str_replace('/', '\\/', $prefix.'/anjungan/pilihan'), escape: false)
        ->assertSee(str_replace('/', '\\/', $prefix.'/anjungan/pasien'), escape: false)
        ->assertSee(str_replace('/', '\\/', $prefix.'/anjungan/antrean'), escape: false);
    $this->withServerVariables($server)->postJson('http://localhost'.$prefix.'/anjungan/cek-peserta', ['nomor' => '123'])
        ->assertUnprocessable();
    $this->get('http://localhost'.$prefix.'/anjungan/cek-peserta')
        ->assertRedirect('http://localhost'.$prefix.'/anjungan');
});

test('kiosk uses the searched NIK when PCare omits it but rejects a different NIK', function (): void {
    app()->forgetInstance(PcareClient::class);
    $nik = '1111111111111111';
    $participant = [
        'noKartu' => '0000000000001', 'nama' => 'Peserta Uji',
        'tglLahir' => '01-01-1980', 'sex' => 'P', 'aktif' => true,
    ];
    Http::fake(['https://pcare.example.test/pcare-rest/peserta/nik/'.$nik => Http::response([
        'metaData' => ['code' => 200], 'response' => 'encrypted-participant',
    ])]);
    $this->mock(BpjsResponseDecoder::class)->shouldReceive('decode')->times(4)->andReturn(
        $participant + ['noKTP' => '-'],
        $participant + ['noKTP' => '', 'nik' => $nik],
        $participant + ['noKTP' => '2222222222222222'],
        $participant + ['noKTP' => '', 'nik' => '2222222222222222'],
    );
    $input = ['mode' => 'scheduled', 'jenis' => 'nik', 'nomor' => $nik];
    DB::connection('khanza')->table('pasien')->where('no_rkm_medis', '000001')->update(['no_peserta' => '0000000000002']);

    $this->postJson(route('kiosk.lookup'), $input)->assertOk()->assertJsonPath('rm', '000001');
    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '000001', 'no_ktp' => $nik, 'no_peserta' => '0000000000001'], 'khanza');
    DB::connection('khanza')->table('pasien')->where('no_rkm_medis', '000001')->update(['no_ktp' => '3333333333333333']);
    $this->postJson(route('kiosk.lookup'), $input)->assertOk()->assertJsonPath('rm', '000001');
    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '000001', 'no_ktp' => $nik], 'khanza');
    $this->postJson(route('kiosk.lookup'), $input)->assertUnprocessable()->assertJsonPath('message', 'Nomor identitas tidak cocok.');
    $this->postJson(route('kiosk.lookup'), $input)->assertUnprocessable()->assertJsonPath('message', 'Nomor identitas tidak cocok.');
});

test('both kiosk tabs find a unique medical record by verified card or NIK despite outdated local details', function (): void {
    $patients = DB::connection('khanza')->table('pasien');
    $patient = (clone $patients)->where('no_rkm_medis', '000001');
    $patient->update(['tgl_lahir' => '1980-01-02', 'no_ktp' => '3333333333333333']);

    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk()->assertJsonPath('rm', '000001');
    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '000001', 'no_ktp' => '1111111111111111', 'no_peserta' => '0000000000001'], 'khanza');
    $this->postJson(route('kiosk.lookup'), kioskLookupData('scheduled'))->assertOk()->assertJsonPath('rm', '000001');

    $patient->update(['no_peserta' => '0000000000002']);
    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk()->assertJsonPath('rm', '000001');
    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '000001', 'no_peserta' => '0000000000001'], 'khanza');

    $patient->update(['no_peserta' => '0000000000002']);
    $patients->insert(array_replace((array) $patient->first(), [
        'no_rkm_medis' => '000002', 'no_ktp' => '2222222222222222', 'no_peserta' => '0000000000001',
    ]));
    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk()->assertJsonPath('rm', null)
        ->assertSee('Data pasien perlu disesuaikan oleh petugas.');
    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '000001', 'no_peserta' => '0000000000002'], 'khanza');
    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '000002', 'no_ktp' => '2222222222222222'], 'khanza');
    $this->postJson(route('kiosk.register'), kioskChoice())->assertUnprocessable();
});

test('online registration posts once before saving the Khanza visit and reuses the receipt after reverification', function (): void {
    Http::fake(['https://pcare.example.test/pcare-rest/pendaftaran' => Http::response([
        'metaData' => ['code' => 201, 'message' => 'CREATED'], 'response' => 'encrypted-registration',
    ], 201)]);
    $this->mock(BpjsResponseDecoder::class)->shouldReceive('decode')
        ->once()->with('encrypted-registration', '1234secret'.now()->timestamp)
        ->andReturn([['field' => 'noUrut', 'message' => 'A007']]);
    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk();
    $this->postJson(route('kiosk.register'), kioskChoice())->assertOk()->assertJsonPath('no_antrean', 'SN-001');
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => '2026/11/26/000001', 'stts' => 'Sudah'], 'khanza');
    $this->assertDatabaseHas('registrasi_prolanis', ['no_rawat' => '2026/11/26/000001', 'peserta_prolanis' => 'DM'], 'khanza');
    $this->assertDatabaseHas('pcare_pendaftaran', [
        'no_rawat' => '2026/11/26/000001', 'no_rkm_medis' => '000001', 'noKartu' => '0000000000001',
        'noUrut' => 'A007', 'status' => 'Terkirim', 'tglDaftar' => '2026-11-26', 'kdPoli' => '001',
        'nmPoli' => 'Poli PCare Uji', 'kunjSakit' => 'Kunjungan Sehat', 'kdTkp' => '10 Rawat Jalan',
    ], 'khanza');
    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk();
    $this->postJson(route('kiosk.register'), kioskChoice())->assertOk()->assertJsonPath('existing', true);
    DB::connection('khanza')->table('pcare_pendaftaran')->where('no_rawat', '2026/11/26/000001')->delete();
    app(PcareClient::class)->shouldReceive('findBridgingRegistration')
        ->twice()->with('0000000000001', '001', '26-11-2026')->andReturn(null, 'A007');

    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk();
    $this->postJson(route('kiosk.register'), kioskChoice())->assertUnprocessable();
    $this->assertDatabaseCount('pcare_pendaftaran', 0, 'khanza');
    $this->postJson(route('kiosk.register'), kioskChoice())->assertOk()
        ->assertJsonPath('existing', true)->assertJsonPath('no_rawat', '2026/11/26/000001');
    $this->assertDatabaseHas('pcare_pendaftaran', [
        'no_rawat' => '2026/11/26/000001', 'noUrut' => 'A007', 'status' => 'Terkirim',
    ], 'khanza');
    $this->assertDatabaseCount('reg_periksa', 1, 'khanza');
    $this->assertDatabaseHas('sumber_antrean', ['no_rawat' => '2026/11/26/000001', 'sumber' => 'Bridging'], 'khanza');
    $this->assertDatabaseCount('sumber_antrean', 1, 'khanza');
    $this->assertDatabaseCount('pcare_pendaftaran', 1, 'khanza');
    Http::assertSentCount(1);
    $logs = DB::table('bridging_logs')->where('operation', 'Anjungan Kunjungan Online');
    expect($logs->count())->toBe(1);
    $log = $logs->first();
    expect($log->outcome)->toBe('success')
        ->and($log->http_status)->toBe(201)
        ->and($log->bpjs_code)->toBe(201)
        ->and($log->user_id)->toBeNull()
        ->and(BridgingLogDetail::display($log->headers, ''))->toContain('text/plain')
        ->and($log->payload)->not->toContain('0000000000001')
        ->and(BridgingLogDetail::display($log->payload, ''))->toContain('0000000000001')
        ->and(BridgingLogDetail::display($log->response, ''))->toContain('CREATED');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/pcare-rest/pendaftaran')
        && $request->hasHeader('Content-Type', 'text/plain')
        && json_decode($request->body(), true)['kdPoli'] === '001'
        && json_decode($request->body(), true)['kdProviderPeserta'] === 'P01');
});

test('an accepted PCare number is recovered without another POST after a failed local write', function (): void {
    Http::fake(['https://pcare.example.test/pcare-rest/pendaftaran' => Http::response([
        'metaData' => ['code' => 201, 'message' => 'CREATED'], 'response' => ['noUrut' => '00008'],
    ], 201)]);
    Schema::connection('khanza')->drop('pcare_pendaftaran');
    app(PcareClient::class)->shouldReceive('findBridgingRegistration')
        ->once()->with('0000000000001', '001', '26-11-2026')->andReturn('00008');

    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk();
    $this->postJson(route('kiosk.register'), kioskChoice())->assertServiceUnavailable();
    $this->assertDatabaseCount('reg_periksa', 0, 'khanza');
    $this->assertDatabaseHas('kiosk_online_registrations', [
        'state' => 'confirmed', 'no_rawat' => null,
    ], 'khanza');

    createKioskPcareTable();
    $this->postJson(route('kiosk.register'), kioskChoice())->assertOk();
    $this->assertDatabaseHas('pcare_pendaftaran', ['no_rawat' => '2026/11/26/000001', 'noUrut' => '00008'], 'khanza');
    Http::assertSentCount(1);
});

test('an uncertain PCare outcome is held without a second POST or a local visit', function (): void {
    Http::fake(['https://pcare.example.test/pcare-rest/pendaftaran' => Http::response([
        'metaData' => ['code' => 201, 'message' => 'CREATED'],
    ], 201)]);
    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk();
    $this->postJson(route('kiosk.register'), kioskChoice())->assertUnprocessable();
    $this->postJson(route('kiosk.register'), kioskChoice())->assertUnprocessable();
    $this->assertDatabaseCount('reg_periksa', 0, 'khanza');
    $this->assertDatabaseCount('sumber_antrean', 0, 'khanza');
    $this->assertDatabaseHas('kiosk_online_registrations', ['state' => 'uncertain', 'no_rawat' => null], 'khanza');
    $this->assertDatabaseCount('pcare_pendaftaran', 0, 'khanza');
    $this->assertDatabaseHas('bridging_logs', ['operation' => 'Anjungan Kunjungan Online', 'outcome' => 'uncertain', 'http_status' => 201]);
    Http::assertSentCount(1);
});

test('a scheduled kiosk visit uses the local schedule without posting to PCare', function (): void {
    Http::fake();
    $this->postJson(route('kiosk.lookup'), kioskLookupData('scheduled'))->assertOk();
    $this->postJson(route('kiosk.selection'))->assertOk()->assertJsonPath('polis.0.kd_poli', 'U01');
    $this->postJson(route('kiosk.register'), kioskChoice())->assertOk();
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => '2026/11/26/000001', 'stts' => 'Belum'], 'khanza');
    $this->assertDatabaseHas('sumber_antrean', ['no_rawat' => '2026/11/26/000001', 'sumber' => 'Bridging'], 'khanza');
    $this->assertDatabaseCount('pcare_pendaftaran', 0, 'khanza');
    Http::assertNothingSent();
});

test('a failed kiosk write provides a reference and logs the failing table without patient identifiers', function (): void {
    Log::spy();
    Http::fake();
    Schema::connection('khanza')->drop('kiosk_online_registrations');

    $this->postJson(route('kiosk.lookup'), kioskLookupData())->assertOk();
    $response = $this->postJson(route('kiosk.register'), kioskChoice())->assertServiceUnavailable()
        ->assertDontSee('SQLSTATE')->assertDontSee('kiosk_online_registrations');

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $message === 'Anjungan gagal menyimpan kunjungan.'
            && $context['table'] === 'kiosk_online_registrations'
            && $context['connection'] === 'khanza'
            && str_contains($response->json('message'), $context['reference'])
            && ! str_contains(json_encode($context), '0000000000001'),
    );
    Http::assertNothingSent();
});

test('a verified new patient gets a Khanza medical record and advances the existing counter', function (): void {
    $db = DB::connection('khanza');
    $schema = Schema::connection('khanza');
    $db->table('pasien')->delete();
    $schema->table('pasien', function (Blueprint $table): void {
        foreach (['jk', 'tmp_lahir', 'nm_ibu', 'gol_darah', 'pekerjaan', 'stts_nikah', 'agama', 'no_tlp', 'umur', 'pnd',
            'namakeluarga', 'kd_pj', 'kd_prop', 'pekerjaanpj', 'alamatpj', 'kelurahanpj', 'kecamatanpj', 'kabupatenpj',
            'propinsipj', 'perusahaan_pasien', 'suku_bangsa', 'bahasa_pasien', 'cacat_fisik', 'email', 'nip'] as $column) {
            $table->string($column)->nullable();
        }
    });
    $schema->create('set_no_rkm_medis', fn (Blueprint $table) => $table->string('no_rkm_medis'));
    $schema->create('propinsi', function (Blueprint $table): void {
        $table->increments('kd_prop');
        $table->string('nm_prop');
    });
    $db->table('set_no_rkm_medis')->insert(['no_rkm_medis' => '000-42']);
    $db->table('propinsi')->insert(['kd_prop' => 1, 'nm_prop' => 'SUMATERA UTARA']);
    $db->table('kabupaten')->insert(['kd_kab' => 1, 'nm_kab' => 'KABUPATEN UJI']);
    $db->table('kecamatan')->insert(['kd_kec' => 1, 'nm_kec' => 'KECAMATAN UJI']);
    $db->table('kelurahan')->insert(['kd_kel' => 1, 'nm_kel' => 'KELURAHAN UJI']);

    $this->postJson(route('kiosk.lookup'), kioskLookupData('scheduled'))->assertOk()
        ->assertJsonPath('participant.nama', 'Peserta Uji')->assertJsonPath('rm', null)->assertJsonPath('rm_notice', null);
    Http::fake([
        '*/provinces.json' => Http::response([['id' => '12', 'name' => 'SUMATERA UTARA']]),
        '*/regencies/12.json' => Http::response([['id' => '1201', 'name' => 'KABUPATEN UJI']]),
        '*/districts/1201.json' => Http::response([['id' => '1201010', 'name' => 'KECAMATAN UJI']]),
        '*/villages/1201010.json' => Http::response([['id' => '1201010001', 'name' => 'KELURAHAN UJI']]),
    ]);
    $this->postJson(route('kiosk.patient.prepare'))->assertOk()->assertJsonPath('no_rkm_medis', '00-00-43');
    $this->postJson(route('kiosk.regions'), ['level' => 'regencies', 'parent' => '12'])->assertOk()
        ->assertJsonPath('options.0.id', '1201');
    $fields = [
        'no_rkm_medis' => '00-00-43', 'province_id' => '12', 'regency_id' => '1201', 'district_id' => '1201010',
        'village_id' => '1201010001', 'alamat_detail' => 'Alamat Uji',
    ];
    $this->postJson(route('kiosk.patient.create'), array_replace($fields, ['village_id' => '1201010009']))->assertUnprocessable();
    $this->postJson(route('kiosk.patient.create'), array_replace($fields, ['no_rkm_medis' => '000043']))->assertUnprocessable();
    $this->postJson(route('kiosk.patient.create'), $fields)->assertOk()->assertJsonPath('rm', '00-00-43');
    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '00-00-43', 'no_peserta' => '0000000000001', 'kd_prop' => 1, 'kd_kel' => 1], 'khanza');
    $this->assertDatabaseHas('set_no_rkm_medis', ['no_rkm_medis' => '000043'], 'khanza');
    Http::assertSentCount(4);
});

test('Khanza admins can update, delete and restore the medical record counter', function (): void {
    $db = DB::connection('khanza');
    $db->getSchemaBuilder()->create('set_no_rkm_medis', fn (Blueprint $table) => $table->string('no_rkm_medis', 15));
    $db->table('set_no_rkm_medis')->insert(['no_rkm_medis' => '000042']);
    $url = route('menu.show', 'setup-rekam-medis');
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->create(['khanza_admin' => true]))->get($url)->assertOk()->assertSee('Setup Rekam Medis');
    $page = Livewire::test('menu.medical-record-setup')->assertSet('number', '000042')
        ->set('number', 'invalid')->call('save')->assertHasErrors('number')
        ->set('number', '000050')->call('save')->assertHasNoErrors()
        ->call('confirmDeletion', '000050')->assertSet('numberToDelete', '000050');
    $this->assertDatabaseHas('set_no_rkm_medis', ['no_rkm_medis' => '000050'], 'khanza');
    $page->call('delete')->assertSet('originalNumber', null);
    $this->assertDatabaseCount('set_no_rkm_medis', 0, 'khanza');
    $page->set('number', '000051')->call('save')->assertHasNoErrors();
    $this->assertDatabaseHas('set_no_rkm_medis', ['no_rkm_medis' => '000051'], 'khanza');
});

test('only Khanza admins can configure the medical record format and invalid digit groups are rejected', function (): void {
    $url = route('menu.show', 'pengaturan-kios');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->create(['khanza_admin' => true]))->get($url)->assertOk()->assertSee('Pengaturan Kios');
    Livewire::test('menu.kiosk-settings')->set('digits', 7)->call('save')->assertHasErrors('groups')
        ->set('groups', '3-2-2')->set('separator', '.')->call('save')->assertHasNoErrors();
    $this->assertDatabaseHas('kiosk_configurations', ['id' => 1, 'rm_digits' => 7, 'rm_groups' => '3-2-2', 'rm_separator' => '.'], 'khanza');
    Schema::connection('khanza')->create('set_no_rkm_medis', fn (Blueprint $table) => $table->string('no_rkm_medis'));
    DB::connection('khanza')->table('set_no_rkm_medis')->insert(['no_rkm_medis' => '000-42']);
    expect(app(KioskPatients::class)->suggestedNumber())->toBe('000.00.43');
});
