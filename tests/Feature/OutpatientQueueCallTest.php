<?php

use App\Actions\CallOutpatientQueue;
use App\Models\User;
use App\Support\BridgingLogDetail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 30)->setTime(9, 0));
    $schema = Schema::connection('khanza');
    foreach ([
        'reg_periksa' => ['no_rawat', 'no_reg', 'no_rkm_medis', 'kd_dokter', 'kd_poli', 'tgl_registrasi', 'jam_reg', 'status_lanjut', 'stts', 'status_bayar', 'kd_pj'],
        'pasien' => ['no_rkm_medis', 'nm_pasien', 'no_peserta'],
        'dokter' => ['kd_dokter', 'nm_dokter', 'status'],
        'poliklinik' => ['kd_poli', 'nm_poli', 'status'],
        'penjab' => ['kd_pj', 'png_jawab'],
        'registrasi_prolanis' => ['no_rawat', 'peserta_prolanis', 'peserta_prb'],
        'maping_poliklinik_pcare' => ['kd_poli_rs', 'kd_poli_pcare'],
        'antripoli' => ['kd_dokter', 'kd_poli', 'status', 'tanggal', 'no_rawat', 'noReg'],
        'antrian_skip' => ['kd_dokter', 'tanggal', 'no_rawat', 'no_reg'],
        'outpatient_queue_calls' => ['no_rawat', 'queue_date', 'kd_dokter', 'kd_poli', 'status', 'called_at', 'bpjs_status',
            'bpjs_outcome', 'bpjs_code', 'bpjs_message', 'bpjs_called_at', 'bpjs_reference'],
    ] as $table => $fields) {
        $schema->create($table, function (Blueprint $definition) use ($fields): void {
            foreach ($fields as $field) {
                $definition->string($field)->nullable();
            }
        });
    }
    $db = DB::connection('khanza');
    $db->table('dokter')->insert(['kd_dokter' => 'D1', 'nm_dokter' => 'Dokter Uji', 'status' => '1']);
    $db->table('poliklinik')->insert(['kd_poli' => 'UMU', 'nm_poli' => 'Poli Umum', 'status' => '1']);
    $db->table('maping_poliklinik_pcare')->insert(['kd_poli_rs' => 'UMU', 'kd_poli_pcare' => '001']);
    for ($number = 1; $number <= 3; $number++) {
        $db->table('pasien')->insert(['no_rkm_medis' => (string) $number, 'nm_pasien' => 'Pasien Uji '.$number, 'no_peserta' => sprintf('%013d', $number)]);
        $db->table('reg_periksa')->insert([
            'no_rawat' => sprintf('2026/11/30/%06d', $number), 'no_reg' => sprintf('DR-%03d', $number),
            'no_rkm_medis' => (string) $number, 'kd_dokter' => 'D1', 'kd_poli' => 'UMU', 'tgl_registrasi' => '2026-11-30',
            'status_lanjut' => 'Ralan', 'stts' => 'Belum',
        ]);
    }
    foreach (['antrol_url' => 'https://antrol.example.test/antreanfktp', 'consumer_id' => '1234',
        'secret_key' => 'fixture-secret', 'antrol_user_key' => 'fixture-key'] as $name => $value) {
        DB::table('bridging_settings')->insert(['name' => $name, 'encrypted_value' => Crypt::encryptString($value), 'updated_at' => now()]);
    }
    Http::preventStrayRequests();
});

test('a missing Antrol queue can be retried and a successful status is preserved on subsequent calls', function () {
    $url = 'https://antrol.example.test/antreanfktp/antrean/panggil';
    Http::fake([$url => Http::sequence()
        ->push(['metadata' => ['code' => 200, 'message' => 'Data tidak ditemukan']])
        ->push(['metadata' => ['code' => 200, 'message' => 'OK']])]);

    $queue = app(CallOutpatientQueue::class);
    $number = '2026/11/30/000001';
    expect($queue->handle('direct', 'D1', 'UMU', $number, 'hadir', 1, null))->toContain('Data tidak ditemukan');
    $this->assertDatabaseHas('outpatient_queue_calls', ['no_rawat' => $number, 'bpjs_outcome' => 'not_found'], 'khanza');
    expect($queue->handle('direct', 'D1', 'UMU', $number, 'hadir', 1, null))->toContain('OK');
    expect($queue->handle('direct', 'D1', 'UMU', $number, 'hadir', 1, null))->toContain('sudah pernah');
    $this->assertDatabaseCount('outpatient_queue_calls', 1, 'khanza');
    $this->assertDatabaseHas('outpatient_queue_calls', ['no_rawat' => $number, 'bpjs_outcome' => 'success', 'bpjs_message' => 'OK'], 'khanza');
    Http::assertSentCount(2);
    $timestamp = (string) now()->timestamp;
    Http::assertSent(fn (Request $request): bool => $request->url() === $url && $request->method() === 'POST'
        && $request->hasHeader('x-cons-id', '1234') && $request->hasHeader('x-timestamp', $timestamp)
        && $request->hasHeader('x-signature', base64_encode(hash_hmac('sha256', '1234&'.$timestamp, 'fixture-secret', true)))
        && $request->hasHeader('user_key', 'fixture-key') && ! $request->hasHeader('X-authorization')
        && $request['waktu'] === now()->getTimestampMs() && $request['nomorkartu'] === '0000000000001'
        && $request['tanggalperiksa'] === '2026-11-30' && $request['kodepoli'] === '001' && $request['status'] === 1);
    $log = DB::table('bridging_logs')->where('outcome', 'not_found')->first();
    expect(json_decode(BridgingLogDetail::display($log->payload, ''), true)['nomorkartu'])->toBe('0000000000001')
        ->and(json_decode(BridgingLogDetail::display($log->response, ''), true)['metadata']['message'])->toBe('Data tidak ditemukan');
});

test('Next advances past skipped patients and Skip offers a separate callback', function () {
    Http::fake(['https://antrol.example.test/*' => Http::response(['metadata' => ['code' => 1, 'message' => 'OK']])]);
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $one = '2026/11/30/000001';
    $two = '2026/11/30/000002';
    $three = '2026/11/30/000003';
    $page = Livewire::test('rawat-jalan.queue')
        ->set('selectedVisit', $one)->call('prepareCall', 'direct')->assertSet('callSelection.visit', $one)
        ->call('confirmCall', 'hadir')
        ->call('prepareCall', 'next')->assertSet('callSelection.visit', $two)
        ->call('confirmCall', 'skip');
    Http::assertSentCount(1);
    $this->assertDatabaseHas('antripoli', ['no_rawat' => $one], 'khanza');
    $this->assertDatabaseHas('antrian_skip', ['no_rawat' => $two], 'khanza');
    $page->call('prepareCall', 'next')->assertSet('callSelection.visit', $three)->call('confirmCall', 'tidak_hadir')
        ->call('prepareCall', 'skipped')->assertSet('callSelection.visit', $two)->call('cancelCall');
    Http::assertSent(fn (Request $request): bool => $request['nomorkartu'] === '0000000000003' && $request['status'] === 2);
    $this->assertDatabaseMissing('antripoli', ['no_rawat' => $one], 'khanza');
    $this->assertDatabaseHas('antripoli', ['no_rawat' => $three], 'khanza');
    $this->assertDatabaseHas('antrian_skip', ['no_rawat' => $two], 'khanza');
    expect(fn () => app(CallOutpatientQueue::class)->handle('next', 'D1', 'UMU', $three, 'hadir', 1, null))
        ->toThrow(ValidationException::class, 'Antrean sudah berubah');
    $this->get(route('rawat-jalan.queue-display'))->assertRedirect(
        URL::signedRoute('rawat-jalan.queue-display.public', absolute: false),
    );
    $page->call('prepareCall', 'skipped')->call('confirmCall', 'hadir');
    $this->assertDatabaseMissing('antrian_skip', ['no_rawat' => $two], 'khanza');
});

test('the signed TV display works without login and only exposes display fields', function () {
    $db = DB::connection('khanza');
    $db->table('outpatient_queue_calls')->insert([
        ['no_rawat' => '2026/11/30/000001', 'queue_date' => '2026-11-30', 'status' => 'hadir', 'called_at' => '2026-11-30 09:00:01'],
        ['no_rawat' => '2026/11/30/000002', 'queue_date' => '2026-11-30', 'status' => 'skip', 'called_at' => '2026-11-30 09:00:02'],
        ['no_rawat' => '2026/11/30/000003', 'queue_date' => '2026-11-30', 'status' => 'hadir', 'called_at' => '2026-11-30 09:00:03'],
    ]);
    $page = URL::signedRoute('rawat-jalan.queue-display.public', absolute: false);
    $feed = URL::signedRoute('rawat-jalan.queue-display.data', absolute: false);

    $this->get('/display/antrean')->assertForbidden();
    $this->getJson('/display/antrean/data')->assertForbidden();
    $this->get($page)->assertOk()->assertSee('Panggilan Saat Ini')->assertSee('Panggilan Sebelumnya')
        ->assertDontSee('Cari modul')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->getJson($feed)->assertOk()
        ->assertJsonPath('latest.number', 'DR-003')->assertJsonPath('latest.patient', 'Pasien Uji 3')
        ->assertJsonPath('latest.clinic', 'Poli Umum')->assertJsonPath('recent.0.number', 'DR-001')
        ->assertDontSee('Pasien Uji 2')->assertDontSee('0000000000003');
});
