<?php

use App\Actions\BpjsResponseDecoder;
use App\Actions\PcareClient;
use App\Models\User;
use App\Support\BridgingLogDetail;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $settings = [
        'pcare_url' => 'https://pcare.example.test/rest/',
        'consumer_id' => '1234', 'secret_key' => 'fixture-secret',
        'username' => 'fixture-user', 'password' => 'fixture-password',
        'application_code' => '095', 'pcare_user_key' => 'fixture-key',
    ];
    foreach ($settings as $name => $value) {
        DB::table('bridging_settings')->insert(['name' => $name, 'encrypted_value' => Crypt::encryptString($value), 'updated_at' => now()]);
    }
    Http::preventStrayRequests();
});

test('the PCare doctor menu requests the doctor list with signed PCare headers', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $this->freezeTime();
    $timestamp = (string) now()->timestamp;
    $this->mock(BpjsResponseDecoder::class)->shouldReceive('decode')
        ->once()->with('encrypted-list-fixture', '1234fixture-secret'.$timestamp)
        ->andReturn(['list' => [['kdDokter' => '0007', 'nmDokter' => 'Dokter PCare Uji']]]);
    Http::fake(['https://pcare.example.test/pcare-rest/dokter/0/500' => Http::response([
        'metaData' => ['code' => 200], 'response' => 'encrypted-list-fixture',
    ])]);

    $this->get(route('menu.show', 'referensi-dokter-pcare'))->assertOk()->assertSee('Referensi Dokter PCare');
    Http::assertNothingSent();
    Livewire::test('menu.pcare-doctors')->call('loadDoctors')->assertHasNoErrors()
        ->assertSee('0007')->assertSee('Dokter PCare Uji');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://pcare.example.test/pcare-rest/dokter/0/500'
        && $request->hasHeader('X-cons-id', '1234')
        && $request->hasHeader('X-signature', base64_encode(hash_hmac('sha256', '1234&'.$timestamp, 'fixture-secret', true)))
        && $request->hasHeader('X-authorization', 'Basic '.base64_encode('fixture-user:fixture-password:095'))
        && $request->hasHeader('user_key', 'fixture-key'));
});

test('subspecialist references use the specialist selected from PCare', function () {
    $this->actingAs(User::factory()->create())->get(route('menu.show', 'referensi-subspesialis-pcare'))->assertForbidden();
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $this->get(route('menu.show', 'referensi-subspesialis-pcare'))->assertOk()->assertSee('pcare-logo.png')
        ->assertSee('Referensi Subspesialis PCare');
    $this->freezeTime();
    $key = '1234fixture-secret'.now()->timestamp;
    $decoder = $this->mock(BpjsResponseDecoder::class);
    $decoder->shouldReceive('decode')->once()->with('specialists', $key)
        ->andReturn(['list' => [['kdSpesialis' => 'ANA', 'nmSpesialis' => 'Anak']]]);
    $decoder->shouldReceive('decode')->once()->with('subspecialists', $key)
        ->andReturn(['list' => [['kdSubSpesialis' => '027', 'nmSubSpesialis' => 'Anak Alergi Imunologi']]]);
    Http::fake([
        'https://pcare.example.test/pcare-rest/spesialis' => Http::response(['metaData' => ['code' => 200], 'response' => 'specialists']),
        'https://pcare.example.test/pcare-rest/spesialis/ANA/subspesialis' => Http::response(['metaData' => ['code' => 200], 'response' => 'subspecialists']),
    ]);

    Livewire::test('menu.pcare-subspecialists')
        ->call('loadSubspecialists')->assertHasErrors('pcare')
        ->call('openSpecialists')->assertSet('showSpecialists', true)->assertSee('Anak')
        ->call('selectSpecialist', 0)->assertSet('showSpecialists', false)
        ->assertSet('specialist', ['code' => 'ANA', 'name' => 'Anak'])
        ->call('loadSubspecialists')->assertHasNoErrors()->assertSee('Anak Alergi Imunologi');

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://pcare.example.test/pcare-rest/spesialis/ANA/subspesialis'
        && $request->hasHeader('user_key', 'fixture-key'));
});

test('PCare retrieves referral facilities and providers from the configured base URL', function () {
    $this->freezeTime();
    $key = '1234fixture-secret'.now()->timestamp;
    $decoder = $this->mock(BpjsResponseDecoder::class);
    $decoder->shouldReceive('decode')->once()->with('facilities', $key)
        ->andReturn(['list' => [['kdSarana' => '9', 'nmSarana' => 'Sarana Uji']]]);
    $decoder->shouldReceive('decode')->once()->with('providers', $key)
        ->andReturn(['list' => [['kdppk' => '0114R049', 'nmppk' => 'PPK Uji', 'kelas' => 'D', 'nmkc' => 'Cabang Uji', 'jadwal' => 'Senin 08:00–12:00']]]);
    Http::fake([
        'https://pcare.example.test/pcare-rest/spesialis/sarana' => Http::response(['metaData' => ['code' => 200], 'response' => 'facilities']),
        'https://pcare.example.test/pcare-rest/spesialis/rujuk/subspesialis/3/sarana/9/tglEstRujuk/28-11-2026' => Http::response(['metaData' => ['code' => 200], 'response' => 'providers']),
    ]);

    $pcare = app(PcareClient::class);
    expect($pcare->facilityReferences())->toBe([['code' => '9', 'name' => 'Sarana Uji']])
        ->and($pcare->referralProviderReferences('3', '9', '28-11-2026'))
        ->toBe([['code' => '0114R049', 'name' => 'PPK Uji', 'class' => 'D', 'branch' => 'Cabang Uji', 'schedule' => 'Senin 08:00–12:00']]);
    Http::assertSentCount(2);
});

test('iCare signs the FKTP POST with doctor credentials and stores its full wire details', function () {
    $this->freezeTime();
    $url = 'https://apijkn.bpjs-kesehatan.go.id/wsihs/api/pcare/validate';
    $history = 'https://mobile-faskes.bpjs-kesehatan.go.id/IHS/historyfaskes?token=fixture-token';
    DB::table('bridging_settings')->whereIn('name', ['username', 'password'])->delete();
    Http::preventStrayRequests();
    Http::fake([$url => Http::sequence()
        ->push(['metaData' => ['code' => 200], 'response' => 'encrypted-history'])
        ->push(['metaData' => ['code' => 200], 'response' => 'encrypted-history'])
        ->push(['metaData' => ['code' => 412, 'message' => 'Peserta belum dilayani']], 412)]);
    $this->mock(BpjsResponseDecoder::class)->shouldReceive('decode')->twice()
        ->with('encrypted-history', '1234fixture-secret'.now()->timestamp)
        ->andReturn(['url' => $history], ['url' => 'https://mobile-faskes.bpjs-kesehatan.go.id.example.test/IHS/historyfaskes?token=fixture']);

    $client = app(PcareClient::class);
    expect($client->icareHistory('0000000000001', 'doctor', 'doctor-password'))->toBe($history)
        ->and($client->icareHistory('0000000000001', 'doctor', 'doctor-password'))->toBeNull();
    expect(fn () => $client->icareHistory('0000000000001', 'doctor', 'doctor-password'))
        ->toThrow(ValidationException::class, 'Peserta belum dilayani');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->url() === $url
        && $request->data() === ['param' => '0000000000001']
        && $request->hasHeader('X-authorization', 'Basic '.base64_encode('doctor:doctor-password:095'))
        && $request->hasHeader('user_key', 'fixture-key'));

    $entry = DB::table('bridging_logs')->where('operation', 'CPPT Cek iCare')->where('outcome', 'success')->first();
    $loggedHeaders = json_decode(BridgingLogDetail::display($entry->headers, ''), true);
    expect($loggedHeaders['X-authorization'])->toBe('Basic '.base64_encode('doctor:doctor-password:095'))
        ->and($loggedHeaders['user_key'])->toBe('fixture-key')
        ->and(BridgingLogDetail::display($entry->response, ''))->toContain('encrypted-history');
    $this->assertDatabaseHas('bridging_logs', ['operation' => 'CPPT Cek iCare', 'outcome' => 'invalid_url', 'bpjs_code' => 200]);
});

test('PCare requests and logs diagnosis reference search', function (): void {
    $url = 'https://pcare.example.test/pcare-rest/diagnosa/demam%20uji/0/500';
    $this->mock(BpjsResponseDecoder::class)->shouldReceive('decode')->once()
        ->andReturn(['list' => [
            ['kdDiag' => 'R50', 'nmDiag' => 'Demam Uji', 'nonSpesialis' => false],
            ['kdDiag' => 'R50.9', 'nmDiag' => 'Demam Lain', 'nonSpesialis' => true],
        ]]);
    Http::fake([$url => Http::response(['metaData' => ['code' => 200], 'response' => 'diagnoses'])]);

    expect(app(PcareClient::class)->diagnosisReferences('demam uji'))->toBe([
        ['code' => 'R50', 'name' => 'Demam Uji', 'nonSpesialis' => false],
        ['code' => 'R50.9', 'name' => 'Demam Lain', 'nonSpesialis' => true],
    ]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === $url
        && $request->hasHeader('Content-Type', 'application/json; charset=utf-8'));
    $this->assertDatabaseHas('bridging_logs', ['operation' => 'Referensi Diagnosa', 'url' => $url, 'outcome' => 'success']);
});

test('PCare requests discharge statuses for the selected care type', function (bool $inpatient, string $parameter) {
    $this->freezeTime();
    $url = 'https://pcare.example.test/pcare-rest/statuspulang/rawatInap/'.$parameter;
    $this->mock(BpjsResponseDecoder::class)->shouldReceive('decode')->once()
        ->andReturn(['list' => [['kdStatusPulang' => '1', 'nmStatusPulang' => 'Pulang Membaik']]]);
    Http::fake([$url => Http::response(['metaData' => ['code' => 200], 'response' => 'statuses'])]);

    expect(app(PcareClient::class)->dischargeStatusReferences($inpatient))
        ->toBe([['code' => '1', 'name' => 'Pulang Membaik']]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === $url
        && $request->hasHeader('Content-Type', 'application/json; charset=utf-8'));
})->with([[true, 'true'], [false, 'false']]);

test('PCare special referral sends the selected code card and estimated date', function () {
    $this->freezeTime();
    $key = '1234fixture-secret'.now()->timestamp;
    $decoder = $this->mock(BpjsResponseDecoder::class);
    $decoder->shouldReceive('decode')->once()->with('providers', $key)
        ->andReturn(['list' => [['kdppk' => '0114R050', 'nmppk' => 'PPK Khusus Uji', 'kelas' => 'B', 'nmkc' => 'Cabang Uji', 'jadwal' => 'Selasa 08:00']]]);
    $decoder->shouldReceive('decode')->once()->with('blood-providers', $key)
        ->andReturn(['list' => [['kdppk' => '0114R051', 'nmppk' => 'PPK Hemofilia Uji']]]);
    $url = 'https://pcare.example.test/pcare-rest/spesialis/rujuk/khusus/IGD/noKartu/0000000000001/tglEstRujuk/29-11-2026';
    $bloodUrl = 'https://pcare.example.test/pcare-rest/spesialis/rujuk/khusus/HEM/subspesialis/30/noKartu/0000000000001/tglEstRujuk/29-11-2026';
    Http::fake([
        $url => Http::response(['metaData' => ['code' => 200], 'response' => 'providers']),
        $bloodUrl => Http::response(['metaData' => ['code' => 200], 'response' => 'blood-providers']),
    ]);

    $pcare = app(PcareClient::class);
    expect($pcare->specialReferralProviderReferences('IGD', '0000000000001', '29-11-2026'))
        ->toBe([['code' => '0114R050', 'name' => 'PPK Khusus Uji', 'class' => 'B', 'branch' => 'Cabang Uji', 'schedule' => 'Selasa 08:00']]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === $url
        && $request->hasHeader('Content-Type', 'application/json; charset=utf-8'));
    expect($pcare->bloodDisorderReferralProviderReferences('HEM', '30', '0000000000001', '29-11-2026'))
        ->toBe([['code' => '0114R051', 'name' => 'PPK Hemofilia Uji', 'class' => '', 'branch' => '', 'schedule' => '']]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === $bloodUrl
        && $request->hasHeader('Content-Type', 'application/json; charset=utf-8'));
});

test('anjungan opens in a new tab, signs a card lookup and decrypts compressed participant data', function () {
    $user = User::factory()->create(['khanza_admin' => true]);
    $this->actingAs($user);
    $this->get(route('dashboard'))->assertSee(route('kiosk.index'))->assertSee('target="_blank"', escape: false);

    $compressed = 'N4IgdghgthIFwgAoFMDOyBOAXCACAqgFYCWIANCBANZbEBm8WGArshWAPYDSE2z8IAAzCRo4QEYQAXyA';
    Http::fake(function (Request $request) use ($compressed) {
        $timestamp = $request->header('X-timestamp')[0];
        $key = hash('sha256', '1234fixture-secret'.$timestamp, true);
        $cipher = openssl_encrypt($compressed, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($key, 0, 16));

        return Http::response(['metaData' => ['code' => 200], 'response' => base64_encode($cipher)]);
    });

    $page = Livewire::test('menu.anjungan')->set('number', '0000000000001')->call('lookup')
        ->assertHasNoErrors()->assertSet('result.outcome', 'success')->assertSee('Peserta Uji');
    Http::assertSent(function (Request $request): bool {
        $timestamp = $request->header('X-timestamp')[0];

        return $request->method() === 'GET'
            && $request->url() === 'https://pcare.example.test/rest/peserta/0000000000001'
            && $request->body() === ''
            && $request->hasHeader('X-cons-id', '1234')
            && $request->hasHeader('X-signature', base64_encode(hash_hmac('sha256', '1234&'.$timestamp, 'fixture-secret', true)))
            && $request->hasHeader('X-authorization', 'Basic '.base64_encode('fixture-user:fixture-password:095'))
            && $request->hasHeader('user_key', 'fixture-key');
    });

    $log = DB::table('bridging_logs')->where('reference', $page->get('result')['reference'])->first();
    expect($log->user_id)->toBe($user->id)
        ->and($log->url)->toBe('https://pcare.example.test/rest/peserta/0000000000001')
        ->and($log->payload)->toBeNull()
        ->and($log->headers)->not->toContain('fixture', '0000000000001', '1234');
    $this->get(route('menu.show', 'log-bridging'))->assertOk()->assertSee($log->reference)->assertDontSee('Peserta Uji');
});

test('a failed BPJS connection logs the attempted reference request once', function () {
    $url = 'https://pcare.example.test/pcare-rest/spesialis/sarana';
    Http::fake([$url => Http::failedConnection()]);

    expect(fn () => app(PcareClient::class)->facilityReferences())->toThrow(ConnectionException::class);

    $this->assertDatabaseCount('bridging_logs', 1);
    $this->assertDatabaseHas('bridging_logs', [
        'url' => $url, 'operation' => 'Referensi Sarana', 'method' => 'GET', 'outcome' => 'connection_error',
        'http_status' => null, 'response' => null,
    ]);
});

test('bridging logs filter by the selected Jakarta calendar day', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 12, 8)->setTime(9, 0));
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));

    foreach ([
        'Log Kemarin' => '2026-12-07 16:59:59',
        'Log Awal Hari' => '2026-12-07 17:00:00',
        'Log Akhir Hari' => '2026-12-08 16:59:59',
        'Log Hari Berikutnya' => '2026-12-08 17:00:00',
    ] as $operation => $timestamp) {
        DB::table('bridging_logs')->insert([
            'reference' => (string) Str::uuid(), 'service' => 'PCare',
            'operation' => $operation, 'method' => 'GET', 'url' => 'https://pcare.example.test',
            'headers' => '{}', 'outcome' => 'success', 'duration_ms' => 1, 'created_at' => $timestamp,
        ]);
    }

    for ($index = 1; $index <= 15; $index++) {
        DB::table('bridging_logs')->insert([
            'reference' => (string) Str::uuid(), 'service' => 'PCare', 'operation' => 'Log Tambahan '.$index,
            'method' => 'GET', 'url' => 'https://pcare.example.test', 'headers' => '{}', 'outcome' => 'success',
            'duration_ms' => 1, 'created_at' => '2026-12-08 08:00:00',
        ]);
    }

    $reference = DB::table('bridging_logs')->where('operation', 'Log Hari Berikutnya')->value('reference');

    Livewire::test('menu.bridging-log')
        ->assertSet('appliedDates', ['2026-12-08', '2026-12-08'])
        ->assertSeeInOrder(['Log Akhir Hari', 'Log Awal Hari'])
        ->assertDontSee('Log Kemarin')->assertDontSee('Log Hari Berikutnya')
        ->set('endDate', '2026-12-09')->assertDontSee('Log Hari Berikutnya')
        ->call('applyDateFilter')->assertSee('Log Hari Berikutnya')->assertSee('Log Akhir Hari')
        ->set('reference', $reference)->assertSee('Log Hari Berikutnya')->assertDontSee('Log Akhir Hari')
        ->set('endDate', '2026-12-07')->call('applyDateFilter')->assertDispatched('toast-show')
        ->assertSet('appliedDates', ['2026-12-08', '2026-12-09']);
});

test('NIK lookup uses its own endpoint and logs failure without leaking upstream messages', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Http::fake(['https://pcare.example.test/*' => Http::response(['metaData' => ['code' => 404, 'message' => 'upstream-sensitive']], 404)]);

    Livewire::test('menu.anjungan')->set('type', 'nik')->set('number', '123')
        ->call('lookup')->assertHasErrors('number')
        ->set('number', '0000000000000001')->call('lookup')->assertSet('result.outcome', 'http_error');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/peserta/nik/0000000000000001'));
    $this->assertDatabaseHas('bridging_logs', ['http_status' => 404, 'bpjs_code' => 404, 'outcome' => 'http_error',
        'url' => 'https://pcare.example.test/rest/peserta/nik/0000000000000001']);
    $this->get(route('menu.show', 'log-bridging'))->assertSee('Siapkan untuk Postman')->assertSee('upstream-sensitive');
    $entry = DB::table('bridging_logs')->first();
    $this->freezeTime();
    $timestamp = (string) now()->timestamp;
    $signature = base64_encode(hash_hmac('sha256', '1234&'.$timestamp, 'fixture-secret', true));
    $authorization = base64_encode('fixture-user:fixture-password:095');
    Livewire::test('menu.bridging-log')
        ->call('postmanRequest', $entry->id, '123')->assertReturned(['error' => 'Masukkan NIK 16 digit.'])
        ->call('postmanRequest', $entry->id, '0000000000000001')->assertReturned([
            'command' => "curl --request GET --url 'https://pcare.example.test/rest/peserta/nik/0000000000000001' "
                ."--header 'X-cons-id: 1234' --header 'X-timestamp: $timestamp' --header 'X-signature: $signature' "
                ."--header 'X-authorization: Basic $authorization' --header 'user_key: fixture-key' "
                ."--header 'Accept: application/json' --header 'Content-Type: application/json'",
        ]);
    Http::assertSentCount(1);
    $this->assertDatabaseCount('bridging_logs', 1);
    $this->actingAs(User::factory()->create())->get(route('menu.show', 'log-bridging'))->assertForbidden();
    Livewire::test('menu.bridging-log')->assertForbidden();
});
