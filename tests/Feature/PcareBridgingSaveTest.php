<?php

use App\Actions\BpjsResponseDecoder;
use App\Actions\SavePcareBridging;
use App\Models\User;
use App\Support\BridgingLogDetail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Schema::connection('khanza')->create('reg_periksa', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->string('stts');
    });
    DB::connection('khanza')->table('reg_periksa')->insert([
        'no_rawat' => bridgingWriteContext()['identity']['no_rawat'], 'stts' => 'Belum',
    ]);
    Schema::connection('khanza')->create('pemeriksaan_ralan', function (Blueprint $table): void {
        $table->string('no_rawat');
        $table->date('tgl_perawatan');
        $table->time('jam_rawat');
        $table->primary(['no_rawat', 'tgl_perawatan', 'jam_rawat']);
        foreach (['nip', 'keluhan', 'pemeriksaan', 'rtl', 'instruksi', 'kesadaran', 'tensi', 'berat',
            'tinggi', 'respirasi', 'lingkar_perut', 'nadi', 'suhu_tubuh'] as $column) {
            $table->string($column)->nullable();
        }
    });

    foreach ([
        'pcare_url' => 'https://pcare.example.test/pcare-rest', 'consumer_id' => '1234',
        'secret_key' => 'test-secret', 'username' => 'test-user', 'password' => 'test-password',
        'application_code' => '095', 'pcare_user_key' => 'test-key',
    ] as $name => $value) {
        DB::table('bridging_settings')->insert(['name' => $name, 'encrypted_value' => Crypt::encryptString($value), 'updated_at' => now()]);
    }
    $common = ['tglDaftar', 'no_rkm_medis', 'nm_pasien', 'noKartu', 'kdPoli', 'nmPoli', 'keluhan',
        'sistole', 'diastole', 'beratBadan', 'tinggiBadan', 'respRate', 'heartRate', 'suhu'];
    $visit = ['created_at', 'noKunjungan', 'kdSadar', 'nmSadar', 'lingkarPerut', 'kdStatusPulang', 'nmStatusPulang', 'tglPulang',
        'kdDokter', 'nmDokter', 'kdDiag1', 'nmDiag1', 'kdDiag2', 'nmDiag2', 'kdDiag3', 'nmDiag3', 'anamnesa',
        'KdAlergiMakanan', 'NmAlergiMakanan', 'KdAlergiUdara', 'NmAlergiUdara', 'KdAlergiObat', 'NmAlergiObat',
        'KdPrognosa', 'NmPrognosa', 'terapi', 'bmhp'];
    $referral = ['tglEstRujuk', 'kdPPK', 'kdSubSpesialis', 'nmSubSpesialis', 'kdTACC', 'nmTACC', 'alasanTACC'];
    foreach ([
        'pcare_pendaftaran' => ['kdProviderPeserta', 'kunjSakit', 'lingkar_perut', 'rujukBalik', 'kdTkp', 'noUrut', 'status'],
        'pcare_kunjungan_umum' => [...$visit, 'status', 'terapi_non_obat'],
        'pcare_rujuk_subspesialis' => [...$visit, ...$referral, 'terapi_non_obat', 'nmPPK', 'kdSarana', 'nmSarana', 'jadwalFaskes'],
        'pcare_rujuk_khusus' => [...$visit, ...$referral, 'terapiObat', 'terapiNonObat', 'kdKhusus', 'nmKhusus', 'catatan', 'NmPPKRujukanKhusus'],
    ] as $table => $columns) {
        Schema::connection('khanza')->create($table, function (Blueprint $table) use ($common, $columns): void {
            $table->string('no_rawat')->primary();
            foreach ([...$common, ...$columns] as $column) {
                $table->string($column)->nullable();
            }
        });
    }
});

function bridgingWriteContext(): array
{
    return [
        'identity' => ['no_rawat' => '2026/11/28/000001', 'no_rkm_medis' => '000001', 'nm_pasien' => 'Pasien Uji'],
        'card' => '0000000000001', 'provider' => '0114A026', 'poliCode' => '001', 'poliName' => 'Umum',
        'complaint' => 'Keluhan uji', 'referralDate' => '2026-11-29',
        'destination' => ['code' => '0114R050', 'name' => 'PPK Uji'],
        'subspecialist' => ['code' => '8', 'name' => 'Hematologi'],
        'facility' => ['code' => '9', 'name' => 'Sarana Uji'],
        'kind' => ['code' => 'THA', 'name' => 'Thalasemia'],
    ];
}

function bridgingWriteInput(): array
{
    return [
        'tglDaftar' => '2026-11-28', 'tglPulang' => '2026-11-28', 'kunjSakit' => 'true', 'kdTkp' => '10',
        'kode-tenaga-medis' => '73229', 'tenaga-medis' => 'Dokter Uji', 'kode-kesadaran' => '01', 'kesadaran' => 'Compos Mentis',
        'kode-diagnosa-1' => 'D56.1', 'diagnosa-1' => 'Diagnosa Uji', 'kode-alergi-makanan' => '00', 'alergi-makanan' => 'Tidak Ada',
        'kode-alergi-udara' => '00', 'alergi-udara' => 'Tidak Ada', 'kode-alergi-obat' => '00', 'alergi-obat' => 'Tidak Ada',
        'kode-prognosa' => '01', 'prognosa' => 'Sanam (Sembuh)', 'suhu' => '36,4', 'lp' => '60',
        'catatan' => 'Catatan rujukan uji',
    ];
}

function pcareCreated(string $field, string $number): mixed
{
    return Http::response(['metaData' => ['code' => 201], 'response' => ['field' => $field, 'message' => $number]], 201);
}

test('editing existing PCare history sends a PUT and updates Khanza only after approval', function (?string $referral, string $table, ?string $specialCode) {
    Http::preventStrayRequests();
    $url = 'https://pcare.example.test/pcare-rest/kunjungan/V1';
    Http::fake([$url => Http::sequence()
        ->push([
            'metaData' => ['code' => 422, 'message' => 'Perubahan ditolak.'],
            'response' => ['errors' => [['field' => 'suhu', 'message' => 'suhu tidak valid']]],
        ], 422)
        ->push(['metaData' => ['code' => 200, 'message' => 'Perubahan diterima PCare.']])]);
    $context = bridgingWriteContext();
    $context['kind']['code'] = $specialCode;
    if ($referral === 'khusus') {
        $context['subspecialist'] = null;
    }
    $context['provider'] = '';
    $context['poliCode'] = '';
    $context['card'] = '0000000114759';
    $historical = [
        'no_rawat' => $context['identity']['no_rawat'], 'noKunjungan' => '011200210322Y000012',
        'noKartu' => $context['card'], 'tglDaftar' => '2026-11-28', 'kdPoli' => '002', 'suhu' => '36,1',
    ];
    DB::connection('khanza')->table($table)->insert($historical);
    $exam = [
        'no_rawat' => $historical['no_rawat'], 'tgl_perawatan' => '2026-11-28',
        'jam_rawat' => '09:30:00', 'suhu_tubuh' => '36.1', 'nip' => 'D01',
    ];
    $olderExam = array_replace($exam, ['jam_rawat' => '08:30:00']);
    DB::connection('khanza')->table('pemeriksaan_ralan')->insert([$exam, $olderExam]);
    $edit = ['table' => $table, 'number' => $historical['noKunjungan'], 'date' => $historical['tglDaftar']];
    $input = array_replace(bridgingWriteInput(), [
        'anamnesa' => 'Objek diperbarui', 'terapi-obat' => 'Plan diperbarui',
        'terapi-non-obat' => 'Instruksi diperbarui', 'sistole' => '120', 'diastole' => '80',
        'bb' => '55.5', 'tb' => '165', 'respiratory-rate' => '20', 'heart-rate' => '72',
    ]);
    unset($input['tglDaftar'], $input['kunjSakit'], $input['kdTkp']);
    $submit = fn () => app(SavePcareBridging::class)->submit($input, $context, true, $referral, -1, '', $edit);

    expect($submit)->toThrow(ValidationException::class, 'Perubahan ditolak. · suhu tidak valid');
    $this->assertDatabaseHas($table, $historical, 'khanza');
    $this->assertDatabaseHas('pemeriksaan_ralan', $exam, 'khanza');
    expect($submit())->toBe('Perubahan kunjungan PCare tersimpan. Pesan BPJS: Perubahan diterima PCare.');
    $this->assertDatabaseHas($table, array_replace($historical, ['suhu' => '36.4']), 'khanza');
    $this->assertDatabaseHas('pemeriksaan_ralan', array_replace($exam, [
        'keluhan' => 'Keluhan uji', 'pemeriksaan' => 'Objek diperbarui', 'rtl' => 'Plan diperbarui',
        'instruksi' => 'Instruksi diperbarui', 'kesadaran' => 'Compos Mentis', 'tensi' => '120/80',
        'berat' => '55.5', 'tinggi' => '165', 'respirasi' => '20', 'lingkar_perut' => '60',
        'nadi' => '72', 'suhu_tubuh' => '36.4',
    ]), 'khanza');
    $this->assertDatabaseHas('pemeriksaan_ralan', $olderExam, 'khanza');
    $this->assertDatabaseCount('pcare_pendaftaran', 0, 'khanza');
    Http::assertSentCount(2);
    Http::assertSent(function (Request $request) use ($url, $historical, $referral, $specialCode): bool {
        $data = json_decode($request->body(), true);
        $routingMatches = match ($referral) {
            null => $data['rujukLanjut'] === null,
            'subspesialis' => $data['rujukLanjut']['subSpesialis']['kdSubSpesialis1'] === '8',
            default => $data['rujukLanjut']['khusus']['kdKhusus'] === $specialCode,
        };

        return $request->method() === 'PUT' && $request->url() === $url
            && $request->hasHeader('Content-Type', 'text/plain') && $request->hasHeader('user_key', 'test-key')
            && $data['noKunjungan'] === $historical['noKunjungan'] && $data['noKartu'] === $historical['noKartu']
            && $data['suhu'] === '36.4'
            && ! array_key_exists('tglDaftar', $data) && ! array_key_exists('kdPoli', $data) && $routingMatches;
    });
    $loggedEdit = DB::table('bridging_logs')->where('method', 'PUT')->where('operation', 'CPPT edit kunjungan');
    expect((clone $loggedEdit)->where('outcome', 'rejected')->where('bpjs_code', 422)->exists())->toBeTrue();
    $log = $loggedEdit->where('outcome', 'success')->first();
    expect($log->url)->toBe($url)
        ->and(json_decode(BridgingLogDetail::display($log->payload, ''), true)['noKunjungan'])->toBe($historical['noKunjungan'])
        ->and(json_decode(BridgingLogDetail::display($log->headers, ''), true)['Content-Type'])->toBe('text/plain')
        ->and(json_decode(BridgingLogDetail::display($log->response, ''), true)['metaData']['code'])->toBe(200);
})->with([
    [null, 'pcare_kunjungan_umum', null],
    ['subspesialis', 'pcare_rujuk_subspesialis', null],
    ['khusus', 'pcare_rujuk_khusus', 'HDL'],
]);

test('changing a referral discharge to outpatient moves the visit only after PCare approves', function (string $referral, string $table) {
    $url = 'https://pcare.example.test/pcare-rest/kunjungan/V1';
    Http::preventStrayRequests();
    Http::fake([$url => Http::sequence()
        ->push(['metaData' => ['code' => 422]], 422)
        ->push(['metaData' => ['code' => 200]])]);
    $context = bridgingWriteContext();
    $context['dischargeStatus'] = ['code' => '3', 'name' => 'Berobat Jalan'];
    if ($referral === 'khusus') {
        $context['kind']['code'] = 'HDL';
        $context['subspecialist'] = null;
    }
    $source = $context['identity'] + [
        'noKunjungan' => 'K-01', 'noKartu' => $context['card'], 'tglDaftar' => '2026-11-28',
        'kdStatusPulang' => '4', 'nmStatusPulang' => 'Rujuk Vertikal',
    ];
    $db = DB::connection('khanza');
    $db->table($table)->insert($source);
    $db->table('pcare_pendaftaran')->insert(['no_rawat' => $source['no_rawat'], 'kdPoli' => '001', 'nmPoli' => 'Umum']);
    $edit = ['table' => $table, 'number' => 'K-01', 'date' => '2026-11-28', 'statusCode' => '4'];
    $submit = fn () => app(SavePcareBridging::class)->submit(bridgingWriteInput(), $context, true, $referral, -1, '', $edit);

    expect($submit)->toThrow(ValidationException::class);
    $this->assertDatabaseHas($table, $source, 'khanza');
    $this->assertDatabaseCount('pcare_kunjungan_umum', 0, 'khanza');

    expect($submit())->toBe('Rujukan PCare dibatalkan dan kunjungan umum tersimpan.');
    $this->assertDatabaseCount($table, 0, 'khanza');
    $this->assertDatabaseHas('pcare_kunjungan_umum', array_replace($source, [
        'kdStatusPulang' => '3', 'nmStatusPulang' => 'Berobat Jalan', 'kdPoli' => '001', 'status' => 'Terkirim',
    ]), 'khanza');
    $this->assertDatabaseCount('pcare_pendaftaran', 1, 'khanza');
    Http::assertSentCount(2);
    Http::assertSent(function (Request $request) use ($url, $referral): bool {
        $payload = json_decode($request->body(), true);
        $routingMatches = $referral === 'subspesialis'
            ? $payload['rujukLanjut']['subSpesialis']['kdSubSpesialis1'] === '8'
            : $payload['rujukLanjut']['khusus']['kdKhusus'] === 'HDL';

        return $request->method() === 'PUT' && $request->url() === $url
            && $payload['noKunjungan'] === 'K-01' && $payload['kdStatusPulang'] === '3' && $routingMatches;
    });
})->with([
    ['subspesialis', 'pcare_rujuk_subspesialis'],
    ['khusus', 'pcare_rujuk_khusus'],
]);

test('editing a general visit moves it to the selected referral table only after approval', function (string $referral, string $table) {
    $url = 'https://pcare.example.test/pcare-rest/kunjungan/V1';
    Http::preventStrayRequests();
    Http::fake([$url => Http::sequence()->push(['metaData' => ['code' => 422]], 422)->push(['metaData' => ['code' => 200]])]);
    $context = bridgingWriteContext();
    if ($referral === 'khusus') {
        $context['kind']['code'] = 'HDL';
        $context['subspecialist'] = null;
    }
    $source = $context['identity'] + [
        'noKunjungan' => 'K-01', 'noKartu' => $context['card'], 'tglDaftar' => '2026-11-28',
        'kdPoli' => '001', 'nmPoli' => 'Umum', 'kdStatusPulang' => '3', 'nmStatusPulang' => 'Berobat Jalan',
        'created_at' => '2026-11-28 08:20:00',
    ];
    DB::connection('khanza')->table('pcare_kunjungan_umum')->insert($source);
    $edit = ['table' => 'pcare_kunjungan_umum', 'number' => 'K-01', 'date' => '2026-11-28', 'statusCode' => '3'];
    $submit = fn () => app(SavePcareBridging::class)->submit(bridgingWriteInput(), $context, true, $referral, 3, '', $edit);

    expect($submit)->toThrow(ValidationException::class);
    $this->assertDatabaseHas('pcare_kunjungan_umum', $source, 'khanza');
    $this->assertDatabaseCount($table, 0, 'khanza');

    expect($submit())->toBe('Kunjungan PCare berhasil diubah menjadi rujukan.');
    $this->assertDatabaseCount('pcare_kunjungan_umum', 0, 'khanza');
    $this->assertDatabaseHas($table, [
        'no_rawat' => $source['no_rawat'], 'noKunjungan' => 'K-01', 'kdStatusPulang' => '4', 'kdTACC' => '3',
        'created_at' => '2026-11-28 08:20:00',
    ], 'khanza');
    Http::assertSentCount(2);
    Http::assertSent(function (Request $request) use ($url, $referral): bool {
        $payload = json_decode($request->body(), true);

        return $request->method() === 'PUT' && $request->url() === $url && $payload['noKunjungan'] === 'K-01'
            && $payload['kdStatusPulang'] === '4' && $payload['kdTacc'] === 3
            && ! array_key_exists('tglDaftar', $payload) && ! array_key_exists('kdPoli', $payload)
            && match ($referral) {
                'subspesialis' => $payload['rujukLanjut']['subSpesialis']['kdSubSpesialis1'] === '8',
                'khusus' => $payload['rujukLanjut']['khusus']['kdKhusus'] === 'HDL',
                default => $payload['rujukLanjut']['khusus']['kdKhusus'] === 'THA',
            };
    });
})->with([
    ['subspesialis', 'pcare_rujuk_subspesialis'],
    ['khusus', 'pcare_rujuk_khusus'],
    ['thalassemia-hemofilia', 'pcare_rujuk_khusus'],
]);

test('PCare records registration only and later resumes with one visit POST', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pcare.example.test/pcare-rest/pendaftaran' => pcareCreated('noUrut', 'A03'),
        'https://pcare.example.test/pcare-rest/kunjungan/V1' => pcareCreated('noKunjungan', 'K-01'),
    ]);
    $writer = app(SavePcareBridging::class);

    $writer->submit(bridgingWriteInput(), bridgingWriteContext(), false, null, -1, '');
    $this->assertDatabaseHas('pcare_pendaftaran', ['noUrut' => 'A03', 'status' => 'Terkirim', 'lingkar_perut' => '60'], 'khanza');
    $this->assertDatabaseCount('pcare_kunjungan_umum', 0, 'khanza');
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => bridgingWriteContext()['identity']['no_rawat'], 'stts' => 'Belum'], 'khanza');
    Http::assertSentCount(1);

    $writer->submit(['suhu' => '36.6'] + bridgingWriteInput() + ['kode-diagnosa-2' => '', 'kode-diagnosa-3' => ' '], bridgingWriteContext(), true, null, -1, '');
    $writer->submit(bridgingWriteInput(), bridgingWriteContext(), true, null, -1, '');
    Http::assertSentCount(2);
    Http::assertSent(function (Request $request): bool {
        $payload = json_decode($request->body(), true);

        return $request->url() === 'https://pcare.example.test/pcare-rest/kunjungan/V1'
            && $request->method() === 'POST' && $request->hasHeader('Content-Type', 'text/plain')
            && $request->hasHeader('user_key', 'test-key') && $payload['tglDaftar'] === '28-11-2026'
            && $payload['suhu'] === '36.6'
            && array_key_exists('rujukLanjut', $payload) && $payload['rujukLanjut'] === null
            && array_key_exists('kdDiag2', $payload) && $payload['kdDiag2'] === null
            && array_key_exists('kdDiag3', $payload) && $payload['kdDiag3'] === null;
    });
    $this->assertDatabaseHas('pcare_kunjungan_umum', ['noKunjungan' => 'K-01', 'kdStatusPulang' => '3'], 'khanza');
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => bridgingWriteContext()['identity']['no_rawat'], 'stts' => 'Sudah'], 'khanza');
});

test('PCare stores referrals only in their selected Khanza table', function (string $type, string $table, ?string $code, ?string $subspecialist) {
    Http::preventStrayRequests();
    Http::fake([
        'https://pcare.example.test/pcare-rest/pendaftaran' => pcareCreated('noUrut', 'A04'),
        'https://pcare.example.test/pcare-rest/kunjungan/V1' => pcareCreated('noKunjungan', 'K-02'),
    ]);
    $context = bridgingWriteContext();
    $context['kind']['code'] = $code;
    $context['subspecialist'] = $subspecialist === null ? null : $context['subspecialist'];

    app(SavePcareBridging::class)->submit(bridgingWriteInput(), $context, true, $type, 3, 'ignored');
    Http::assertSentCount(2);
    Http::assertSent(function (Request $request) use ($code, $subspecialist): bool {
        $expected = $code === null
            ? ['kdppk' => '0114R050', 'tglEstRujuk' => '29-11-2026', 'subSpesialis' => ['kdSubSpesialis1' => '8', 'kdSarana' => '9'], 'khusus' => null]
            : ['kdppk' => '0114R050', 'tglEstRujuk' => '29-11-2026', 'subSpesialis' => null, 'khusus' => ['kdKhusus' => $code, 'kdSubSpesialis' => $subspecialist, 'catatan' => 'Catatan rujukan uji']];

        $payload = json_decode($request->body(), true);

        return $request->url() === 'https://pcare.example.test/pcare-rest/kunjungan/V1'
            && $payload['rujukLanjut'] === $expected && $payload['kdStatusPulang'] === '4'
            && $payload['alasanTacc'] === 'D56.1 - Diagnosa Uji';
    });
    $this->assertDatabaseCount('pcare_kunjungan_umum', 0, 'khanza');
    $this->assertDatabaseHas($table, ['noKunjungan' => 'K-02', 'kdPPK' => '0114R050', 'kdSubSpesialis' => $subspecialist], 'khanza');
    expect(DB::connection('khanza')->table($table)->where('noKunjungan', 'K-02')->value('created_at'))->not->toBeNull();
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => $context['identity']['no_rawat'], 'stts' => 'Sudah'], 'khanza');
})->with([
    ['subspesialis', 'pcare_rujuk_subspesialis', null, '8'],
    ['khusus', 'pcare_rujuk_khusus', 'HDL', null],
    ['thalassemia-hemofilia', 'pcare_rujuk_khusus', 'THA', '8'],
]);

test('duplicate PCare registration is recovered only from a matching remote entry', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pcare.example.test/pcare-rest/pendaftaran' => Http::response(['metaData' => ['code' => 409]], 409),
        'https://pcare.example.test/pcare-rest/pendaftaran/tglDaftar/28-11-2026/0/100' => Http::response(['metaData' => ['code' => 200], 'response' => 'fixture']),
        'https://pcare.example.test/pcare-rest/kunjungan/V1' => pcareCreated('noKunjungan', 'K-03'),
    ]);
    $this->mock(BpjsResponseDecoder::class)->shouldReceive('decode')->once()->andReturn(['list' => [[
        'noUrut' => 'B3', 'tgldaftar' => '28-11-2026', 'peserta' => ['noKartu' => '0000000000001'], 'poli' => ['kdPoli' => '001'],
    ]]]);

    app(SavePcareBridging::class)->submit(bridgingWriteInput(), bridgingWriteContext(), true, null, -1, '');
    $this->assertDatabaseHas('pcare_pendaftaran', ['noUrut' => 'B3'], 'khanza');
    $this->assertDatabaseHas('pcare_kunjungan_umum', ['noKunjungan' => 'K-03'], 'khanza');
    Http::assertSentCount(3);
});

test('a PCare validation message reaches CPPT even when the HTTP response is successful', function (array $details, string $expected): void {
    Http::preventStrayRequests();
    $message = 'Gagal simpan! Terdapat data yang tidak sesuai kriteria. Input Rentang Heart Rate adalah 30-160';
    Http::fake([
        'https://pcare.example.test/pcare-rest/pendaftaran' => pcareCreated('noUrut', 'A05'),
        'https://pcare.example.test/pcare-rest/kunjungan/V1' => Http::response([
            'response' => $details, 'metaData' => ['message' => $message, 'code' => 203],
        ]),
    ]);

    $save = fn () => app(SavePcareBridging::class)->submit(bridgingWriteInput(), bridgingWriteContext(), true, null, -1, '');

    expect($save)->toThrow(ValidationException::class, $message.$expected);
    $this->assertDatabaseHas('pcare_pendaftaran', ['noUrut' => 'A05'], 'khanza');
    $this->assertDatabaseCount('pcare_kunjungan_umum', 0, 'khanza');
    $this->assertDatabaseHas('bridging_logs', ['operation' => 'CPPT kunjungan', 'bpjs_code' => 203, 'outcome' => 'rejected']);
})->with([
    'metadata only' => [[], ''],
    'metadata and response details' => [
        [['field' => 'heartRate', 'message' => '<b>Periksa nilai nadi.</b>'], ['message' => 'Isi tekanan darah.']],
        ' · Periksa nilai nadi. · Isi tekanan darah.',
    ],
]);

test('an uncertain log does not block a new visit POST when only registration is saved', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pcare.example.test/pcare-rest/pendaftaran' => pcareCreated('noUrut', 'A05'),
        'https://pcare.example.test/pcare-rest/kunjungan/V1' => Http::sequence()->push([
            'metaData' => ['code' => 404, 'message' => 'Data pendaftaran tidak ditemukan.'], 'response' => null,
        ], 412)->push(['metaData' => ['code' => 201], 'response' => ['field' => 'noKunjungan', 'message' => 'K-05']], 201),
    ]);
    $writer = app(SavePcareBridging::class);
    $save = fn () => $writer->submit(bridgingWriteInput(), bridgingWriteContext(), true, null, -1, '');

    expect($save)->toThrow(ValidationException::class, 'Kunjungan belum dapat dipastikan. Pesan BPJS: Data pendaftaran tidak ditemukan.');
    Http::assertSentCount(2);
    $this->assertDatabaseHas('pcare_pendaftaran', ['noUrut' => 'A05'], 'khanza');
    $this->assertDatabaseCount('pcare_kunjungan_umum', 0, 'khanza');
    $log = DB::table('bridging_logs')->where('operation', 'CPPT kunjungan')->first();
    expect($log->outcome)->toBe('uncertain')
        ->and($log->http_status)->toBe(412)
        ->and($log->url)->toBe('https://pcare.example.test/pcare-rest/kunjungan/V1')
        ->and($log->payload)->not->toContain('0000000000001')
        ->and(json_decode(BridgingLogDetail::display($log->payload, ''), true)['noKartu'])->toBe('0000000000001')
        ->and(json_decode(BridgingLogDetail::display($log->headers, ''), true)['Content-Type'])->toBe('text/plain')
        ->and(json_decode(BridgingLogDetail::display($log->headers, ''), true)['X-authorization'])->toBe('Basic '.base64_encode('test-user:test-password:095'))
        ->and(BridgingLogDetail::display($log->response, ''))->toContain('Data pendaftaran tidak ditemukan.');

    expect($save())->toBe('Kunjungan PCare tersimpan.')
        ->and($save())->toBe('Kunjungan PCare sudah tercatat.');
    $this->assertDatabaseHas('pcare_kunjungan_umum', ['noKunjungan' => 'K-05'], 'khanza');
    expect(DB::table('bridging_logs')->where('operation', 'CPPT kunjungan')->distinct()->count('reference'))->toBe(2);
    Http::assertSentCount(3);
});

test('a logging failure does not block PCare registration or the local write', function () {
    Schema::drop('bridging_logs');
    Http::preventStrayRequests();
    Http::fake(['https://pcare.example.test/pcare-rest/pendaftaran' => pcareCreated('noUrut', 'A07')]);

    expect(app(SavePcareBridging::class)->submit(bridgingWriteInput(), bridgingWriteContext(), false, null, -1, ''))
        ->toBe('Pendaftaran PCare tersimpan.');
    $this->assertDatabaseHas('pcare_pendaftaran', ['noUrut' => 'A07'], 'khanza');
    Http::assertSentCount(1);
});

test('PCare rejection allows a corrected visit retry without repeating registration', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://pcare.example.test/pcare-rest/pendaftaran' => pcareCreated('noUrut', 'A06'),
        'https://pcare.example.test/pcare-rest/kunjungan/V1' => Http::sequence()
            ->push([
                'response' => [['field' => 'suhu', 'message' => 'suhu tidak valid']],
                'metaData' => ['code' => 412, 'message' => 'PRECONDITION_FAILED'],
            ], 412)
            ->push(['metaData' => ['code' => 201], 'response' => [['field' => 'noKunjungan', 'message' => 'K-06']]], 201),
    ]);
    $writer = app(SavePcareBridging::class);
    $save = fn () => $writer->submit(bridgingWriteInput(), bridgingWriteContext(), true, null, -1, '');

    expect($save)->toThrow(ValidationException::class, 'suhu tidak valid');
    $this->assertDatabaseHas('pcare_pendaftaran', ['noUrut' => 'A06'], 'khanza');
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => bridgingWriteContext()['identity']['no_rawat'], 'stts' => 'Belum'], 'khanza');
    expect($save())->toBe('Kunjungan PCare tersimpan.');
    $this->assertDatabaseHas('pcare_kunjungan_umum', ['noKunjungan' => 'K-06'], 'khanza');
    Http::assertSentCount(3);
    $logs = DB::table('bridging_logs')->where('operation', 'CPPT kunjungan')->get()->keyBy('outcome');
    expect($logs->keys()->all())->toContain('success', 'rejected')
        ->and(json_decode(BridgingLogDetail::display($logs['success']->response, ''), true)['response'])->toBe([['field' => 'noKunjungan', 'message' => 'K-06']])
        ->and(json_decode(BridgingLogDetail::display($logs['rejected']->response, ''), true)['metaData']['code'])->toBe(412);
    DB::table('bridging_logs')->where('operation', 'CPPT kunjungan')->where('outcome', 'success')
        ->update(['created_at' => '2026-12-03 11:14:54']);
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 12, 3)->setTime(18, 30));
    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->get(route('menu.show', 'log-bridging'))->assertOk()
        ->assertSee('2026-12-03 18:14:54 WIB')
        ->assertSee('https://pcare.example.test/pcare-rest/kunjungan/V1')
        ->assertSee('Respons')->assertSee('noKunjungan')->assertSee('0000000000001')->assertSee('K-06')
        ->assertSee('Basic '.base64_encode('test-user:test-password:095'));
});
