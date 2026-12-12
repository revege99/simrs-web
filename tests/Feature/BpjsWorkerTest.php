<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 29)->setTime(9, 0));
    $schema = Schema::connection('khanza');
    $migration = require glob(database_path('migrations/*prepare_bpjs_worker_tables.php'))[0];
    DB::usingConnection('khanza', function () use ($migration): void {
        Schema::clearResolvedInstance('db.schema');
        $migration->up();
        Schema::clearResolvedInstance('db.schema');
    });
    $tables = [
        'reg_periksa' => ['no_rawat', 'no_reg', 'no_rkm_medis', 'kd_dokter', 'kd_poli', 'kd_pj', 'tgl_registrasi', 'stts'],
        'pasien' => ['no_rkm_medis', 'no_ktp', 'no_peserta', 'no_tlp'],
        'dokter' => ['kd_dokter', 'nm_dokter'],
        'poliklinik' => ['kd_poli', 'nm_poli'],
        'maping_dokter_pcare' => ['kd_dokter', 'kd_dokter_pcare'],
        'maping_poliklinik_pcare' => ['kd_poli_rs', 'kd_poli_pcare'],
        'jadwal' => ['kd_dokter', 'hari_kerja', 'jam_mulai', 'jam_selesai'],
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

    $db = DB::connection('khanza');
    $db->table('reg_periksa')->insert(['no_rawat' => '2026/11/29/000001', 'no_reg' => 'SN-052', 'no_rkm_medis' => 'RM01',
        'kd_dokter' => 'D01', 'kd_poli' => 'RS01', 'kd_pj' => 'BPJ', 'tgl_registrasi' => '2026-11-29', 'stts' => 'Belum']);
    $db->table('pasien')->insert(['no_rkm_medis' => 'RM01', 'no_ktp' => '1234567890123456', 'no_peserta' => '0001234567890', 'no_tlp' => '081000000001']);
    $db->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Uji']);
    $db->table('poliklinik')->insert(['kd_poli' => 'RS01', 'nm_poli' => 'Poli Uji']);
    $db->table('maping_dokter_pcare')->insert(['kd_dokter' => 'D01', 'kd_dokter_pcare' => '1234']);
    $db->table('maping_poliklinik_pcare')->insert(['kd_poli_rs' => 'RS01', 'kd_poli_pcare' => '001']);
    $db->table('jadwal')->insert(['kd_dokter' => 'D01', 'hari_kerja' => 'AKHAD', 'jam_mulai' => '08:00:00', 'jam_selesai' => '12:00:00']);
    foreach (['antrol_url' => 'https://bpjs.example.test/antreanfktp', 'pcare_url' => 'https://bpjs.example.test/pcare-rest',
        'consumer_id' => '1234', 'secret_key' => 'fixture-key', 'username' => 'fixture-user', 'password' => 'fixture-password',
        'application_code' => '095', 'antrol_user_key' => 'fixture-antrol', 'pcare_user_key' => 'fixture-pcare'] as $name => $value) {
        DB::table('bridging_settings')->insert(['name' => $name, 'encrypted_value' => Crypt::encryptString($value), 'updated_at' => now()]);
    }
    Http::preventStrayRequests();
});

afterEach(function (): void {
    DB::purge('khanza');
});

test('both worker checks validate configuration without making BPJS requests', function (): void {
    Http::fake();
    $this->artisan('service:antrean-fktp-add', ['--check' => true])->assertSuccessful();
    $this->artisan('service:registrasi-prolanis-sync', ['--check' => true])->assertSuccessful();
    Http::assertNothingSent();
    $this->assertDatabaseCount('service_runs', 0, 'khanza');
});

test('antrean uses the existing mapping and sends once while keeping only a compact delivery result', function (): void {
    Http::fake(['*' => Http::response(['metadata' => ['code' => 200, 'message' => 'OK'], 'response' => ['private' => 'do not retain']])]);
    $this->artisan('service:antrean-fktp-add', ['--once' => true])->assertSuccessful();
    $this->artisan('service:antrean-fktp-add', ['--once' => true])->assertSuccessful();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://bpjs.example.test/antreanfktp/antrean/add'
        && $request->hasHeader('X-authorization', 'Basic '.base64_encode('fixture-user:fixture-password:095'))
        && $request['jampraktek'] === '08:00-12:00' && $request['kodepoli'] === '001'
        && $request['nomorantrean'] === 'SN-052' && $request['angkaantrean'] === 52);
    $this->assertDatabaseCount('antrean_terkirim_bpjs', 1, 'khanza');
    $this->assertDatabaseHas('antrean_terkirim_bpjs', ['worker_state' => 'accepted', 'worker_attempts' => 1, 'status_code' => 200, 'response' => null], 'khanza');
    $this->assertDatabaseCount('bridging_logs', 1);
    $this->assertDatabaseHas('bridging_logs', ['service' => 'Antrol', 'operation' => 'Tambah Antrean', 'outcome' => 'success']);
});

test('legacy accepted and cancelled visits are not sent again', function (): void {
    Http::fake();
    DB::connection('khanza')->table('antrean_terkirim_bpjs')->insert([
        'no_rawat' => '2026/11/29/000001', 'tgl_kirim' => now(), 'status_code' => 201,
        'message' => 'Peserta sudah terdaftar di poli tersebut pada hari ini', 'response' => 'existing data',
    ]);
    $this->artisan('service:antrean-fktp-add', ['--once' => true])->assertSuccessful();
    DB::connection('khanza')->table('reg_periksa')->update(['no_rawat' => '2026/11/29/000002', 'stts' => 'Batal']);
    $this->artisan('service:antrean-fktp-add', ['--once' => true])->assertSuccessful();
    Http::assertNothingSent();
    $this->assertDatabaseHas('antrean_terkirim_bpjs', ['response' => 'existing data'], 'khanza');
});

test('a rejected queue retries on the next scan and an ambiguous result stays held', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(['metadata' => ['code' => 400, 'message' => 'private rejection']], 400)
        ->push(['metadata' => ['code' => 502, 'message' => 'private gateway response']], 502)]);
    $this->artisan('service:antrean-fktp-add', ['--once' => true])->assertSuccessful();
    $this->assertDatabaseHas('antrean_terkirim_bpjs', [
        'worker_state' => 'retry', 'worker_attempts' => 1, 'message' => 'ditolak_bpjs', 'worker_retry_at' => null,
    ], 'khanza');
    DB::connection('khanza')->table('antrean_terkirim_bpjs')->update(['worker_retry_at' => now()->addMinutes(5)]);
    $this->artisan('service:antrean-fktp-add', ['--once' => true])->assertSuccessful();
    $this->travel(20)->minutes();
    $this->artisan('service:antrean-fktp-add', ['--once' => true])->assertSuccessful();
    Http::assertSentCount(2);
    $this->assertDatabaseCount('antrean_terkirim_bpjs', 1, 'khanza');
    $this->assertDatabaseHas('antrean_terkirim_bpjs', ['worker_state' => 'uncertain', 'worker_attempts' => 2, 'worker_http_status' => 502, 'response' => null], 'khanza');
});

test('an in-flight record stays sending even after ten minutes', function (): void {
    Http::preventStrayRequests();
    $visit = '2026/11/29/000001';
    DB::connection('khanza')->table('antrean_terkirim_bpjs')->insert([
        'no_rawat' => $visit, 'worker_key' => hash('sha256', $visit), 'worker_state' => 'sending',
        'worker_attempts' => 1, 'tgl_kirim' => now('Asia/Jakarta')->subMinutes(20),
    ]);

    $this->artisan('service:antrean-fktp-add', ['--once' => true])->assertSuccessful();

    Http::assertNothingSent();
    $this->assertDatabaseHas('antrean_terkirim_bpjs', [
        'no_rawat' => $visit, 'worker_state' => 'sending', 'worker_attempts' => 1,
    ], 'khanza');
});

test('prolanis looks up the card first and logs the NO_CONTENT result once', function (): void {
    Http::fake(['*' => Http::response('NO_CONTENT', 404)]);
    $this->artisan('service:registrasi-prolanis-sync', ['--once' => true])->assertSuccessful();
    $this->artisan('service:registrasi-prolanis-sync', ['--once' => true])->assertSuccessful();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/pcare-rest/peserta/noka/0001234567890'));
    $this->assertDatabaseHas('registrasi_prolanis', ['no_rawat' => '2026/11/29/000001', 'peserta_prolanis' => null, 'peserta_prb' => null], 'khanza');
    $this->assertDatabaseCount('bridging_logs', 1);
    $this->assertDatabaseHas('bridging_logs', ['service' => 'PCare', 'operation' => 'Sinkron Prolanis', 'outcome' => 'no_content', 'http_status' => 404]);
});
