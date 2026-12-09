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
use Illuminate\Support\Js;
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
        'maping_poliklinik_pcare' => ['kd_poli_rs', 'kd_poli_pcare', 'panggil_poli', 'polisakit'],
        'antripoli' => ['kd_dokter', 'kd_poli', 'status', 'tanggal', 'no_rawat', 'noReg'],
        'antrian_skip' => ['kd_dokter', 'tanggal', 'no_rawat', 'no_reg'],
        'antrean_fktp_cancellations' => ['no_rawat', 'status', 'waktu_batal'],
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
    $schema->create('antrean_fktp_attendances', function (Blueprint $table): void {
        $table->string('no_rawat', 17)->primary();
        $table->dateTime('waktu_hadir')->nullable();
        $table->dateTime('waktu_tidak_hadir')->nullable();
        $table->unsignedBigInteger('waktu_payload')->nullable();
    });
    $db->table('dokter')->insert(['kd_dokter' => 'D1', 'nm_dokter' => 'Dokter Uji', 'status' => '1']);
    $db->table('poliklinik')->insert(['kd_poli' => 'UMU', 'nm_poli' => 'Poli Umum', 'status' => '1']);
    $db->table('maping_poliklinik_pcare')->insert(['kd_poli_rs' => 'UMU', 'kd_poli_pcare' => '001', 'panggil_poli' => '1', 'polisakit' => 'true']);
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

test('Antrol cancellation sends only after confirmation and logs BPJS feedback', function (): void {
    $url = 'https://antrol.example.test/antreanfktp/antrean/batal';
    Http::fake([$url => Http::sequence()
        ->push(['metadata' => ['code' => 400, 'message' => 'Antrean sudah dilayani']], 400)
        ->push(['metadata' => ['code' => 200, 'message' => 'Antrean berhasil dibatalkan']])]);
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D1']));
    $visit = '2026/11/30/000001';
    $page = Livewire::test('rawat-jalan.queue')->call('openQueueCancellation', $visit)
        ->assertSee('Konfirmasi pembatalan antrean BPJS')->call('confirmQueueCancellation')->assertHasErrors('cancellationReason');
    Http::assertNothingSent();

    $page->set('cancellationReason', 'Perubahan jadwal dokter')->call('confirmQueueCancellation')
        ->assertDispatched('toast-show', slots: ['text' => 'Antrean sudah dilayani', 'heading' => 'Antrean belum dibatalkan'])
        ->assertSet('cancelSelection.number', $visit);
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => $visit, 'stts' => 'Belum'], 'khanza');
    $this->assertDatabaseMissing('antrean_fktp_cancellations', ['no_rawat' => $visit], 'khanza');

    $page->call('confirmQueueCancellation')->assertSet('cancelSelection', null)
        ->assertDispatched('toast-show', slots: ['text' => 'Antrean berhasil dibatalkan', 'heading' => 'Antrean BPJS dibatalkan']);

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === $url && $request->method() === 'POST'
        && $request->hasHeader('user_key', 'fixture-key') && ! $request->hasHeader('X-authorization')
        && $request->data() === ['tanggalperiksa' => '2026-11-30', 'kodepoli' => '001', 'nomorkartu' => '0000000000001', 'alasan' => 'Perubahan jadwal dokter']);
    $this->assertDatabaseHas('bridging_logs', ['operation' => 'Batalkan Antrean', 'outcome' => 'success', 'bpjs_code' => 200]);
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => $visit, 'stts' => 'Batal'], 'khanza');
    $this->assertDatabaseHas('antrean_fktp_cancellations', [
        'no_rawat' => $visit, 'status' => 'Batal', 'waktu_batal' => '2026-11-30 09:00:00',
    ], 'khanza');
});

test('a missing Antrol queue can be retried and a successful status is preserved on subsequent calls', function () {
    $url = 'https://antrol.example.test/antreanfktp/antrean/panggil';
    Http::fake([$url => Http::sequence()
        ->push(['metadata' => ['code' => 200, 'message' => 'Data tidak ditemukan']])
        ->push(['metadata' => ['code' => 201, 'message' => 'Ditolak']])
        ->push(['metadata' => ['code' => 200, 'message' => 'OK']])]);

    $queue = app(CallOutpatientQueue::class);
    $number = '2026/11/30/000001';
    expect($queue->handle('direct', 'D1', 'UMU', $number, 'hadir', 1, null))->toContain('Data tidak ditemukan');
    $this->assertDatabaseHas('outpatient_queue_calls', ['no_rawat' => $number, 'bpjs_outcome' => 'not_found'], 'khanza');
    $this->assertDatabaseMissing('antrean_fktp_attendances', ['no_rawat' => $number], 'khanza');
    expect($queue->handle('direct', 'D1', 'UMU', $number, 'hadir', 1, null))->toContain('Antrol menolak');
    $this->assertDatabaseMissing('antrean_fktp_attendances', ['no_rawat' => $number], 'khanza');
    expect($queue->handle('direct', 'D1', 'UMU', $number, 'hadir', 1, null))->toContain('OK');
    expect($queue->handle('direct', 'D1', 'UMU', $number, 'tidak_hadir', 1, null))->toContain('sudah pernah');
    $this->assertDatabaseHas('antrean_fktp_attendances', [
        'no_rawat' => $number, 'waktu_hadir' => '2026-11-30 09:00:00',
        'waktu_tidak_hadir' => null, 'waktu_payload' => now()->getTimestampMs(),
    ], 'khanza');
    $this->assertDatabaseCount('outpatient_queue_calls', 1, 'khanza');
    $this->assertDatabaseHas('outpatient_queue_calls', ['no_rawat' => $number, 'bpjs_outcome' => 'success', 'bpjs_message' => 'OK'], 'khanza');
    Http::assertSentCount(3);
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

test('the CPPT call button announces its visit and sends attendance to Antrol', function (string $attendance, int $status): void {
    Http::fake(['https://antrol.example.test/antreanfktp/antrean/panggil' => Http::response(['metadata' => ['code' => 200, 'message' => 'Ok']])]);
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D1']));
    $visit = '2026/11/30/000002';

    $page = Livewire::test('rawat-jalan.queue', ['callVisit' => $visit])
        ->assertSee('Panggil')->assertDontSee('Panggil Next')
        ->set('selectedVisit', '2026/11/30/000001')
        ->call('prepareCall', 'direct')->assertSet('callSelection.visit', $visit)
        ->assertSee('Hadir')->assertSee('Tidak Hadir');
    Http::assertNothingSent();
    $this->getJson(URL::signedRoute('rawat-jalan.queue-display.data', absolute: false))
        ->assertOk()->assertJsonPath('latest.number', 'DR-002')->assertJsonPath('latest.patient', 'Pasien Uji 2');

    $page->call('confirmCall', $attendance)->assertSet('callSelection', null);
    Http::assertSent(fn (Request $request): bool => $request->data() === [
        'tanggalperiksa' => '2026-11-30', 'kodepoli' => '001', 'nomorkartu' => '0000000000002',
        'status' => $status, 'waktu' => now()->getTimestampMs(),
    ]);
})->with([['hadir', 1], ['tidak_hadir', 2]]);

test('a previous pending or uncertain call sends normally until attendance is recorded', function (string $outcome): void {
    $url = 'https://antrol.example.test/antreanfktp/antrean/panggil';
    Http::fake([$url => Http::response(['metadata' => ['code' => 200, 'message' => 'Ok']])]);
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D1']));
    $number = '2026/11/30/000001';
    DB::connection('khanza')->table('outpatient_queue_calls')->insert([
        'no_rawat' => $number, 'queue_date' => '2026-11-30', 'status' => 'hadir',
        'called_at' => '2026-11-30 08:55:00', 'bpjs_status' => 1, 'bpjs_outcome' => $outcome,
    ]);
    $page = Livewire::test('rawat-jalan.queue', ['callVisit' => $number])
        ->call('prepareCall', 'direct')->assertDontSee('Kirim Ulang ke BPJS');
    Http::assertNothingSent();
    $page->call('confirmCall', 'tidak_hadir')->assertSet('callSelection', null);
    Http::assertSent(fn (Request $request): bool => $request->url() === $url && $request['status'] === 2
        && $request['nomorkartu'] === '0000000000001' && $request['waktu'] === now()->getTimestampMs());
    $this->assertDatabaseHas('outpatient_queue_calls', ['no_rawat' => $number, 'bpjs_outcome' => 'success'], 'khanza');
    $this->assertDatabaseHas('antrean_fktp_attendances', ['no_rawat' => $number, 'waktu_hadir' => null, 'waktu_tidak_hadir' => '2026-11-30 09:00:00'], 'khanza');
    $page->call('prepareCall', 'direct')->call('confirmCall', 'hadir')
        ->assertDispatched('toast-show', slots: ['text' => 'Display diperbarui. Antrol sudah pernah menerima status pasien ini.', 'heading' => 'Pemanggilan antrean']);
    Http::assertSentCount(1);
})->with(['pending', 'uncertain']);

test('Next advances past skipped patients and Skip offers a separate callback', function () {
    Http::fake(['https://antrol.example.test/*' => Http::response(['metadata' => ['code' => 200, 'message' => 'Ok']])]);
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $one = '2026/11/30/000001';
    $two = '2026/11/30/000002';
    $three = '2026/11/30/000003';
    $page = Livewire::test('rawat-jalan.queue')
        ->set('selectedVisit', $one)->call('prepareCall', 'direct')->assertSet('callSelection.visit', $one);
    Http::assertNothingSent();
    $feed = URL::signedRoute('rawat-jalan.queue-display.data', absolute: false);
    $this->getJson($feed)->assertOk()
        ->assertJsonPath('latest.number', 'DR-001')->assertJsonPath('latest.patient', 'Pasien Uji 1')
        ->assertJsonPath('latest.clinic', 'Poli Umum')->assertJsonPath('latest.doctor', 'Dokter Uji')
        ->assertJsonPath('latest.called_at', '2026-11-30 09:00:00.000000');
    $this->assertDatabaseHas('outpatient_queue_calls', ['no_rawat' => $one, 'status' => 'dipanggil'], 'khanza');

    $this->travel(1)->seconds();
    $page->call('confirmCall', 'hadir');
    $this->getJson($feed)->assertJsonPath('latest.called_at', '2026-11-30 09:00:00.000000');

    $page
        ->call('prepareCall', 'next')->assertSet('callSelection.visit', $two)
        ->call('confirmCall', 'skip');
    Http::assertSentCount(1);
    $this->assertDatabaseHas('antripoli', ['no_rawat' => $one], 'khanza');
    $this->assertDatabaseHas('antrian_skip', ['no_rawat' => $two], 'khanza');
    $this->assertDatabaseMissing('antrean_fktp_attendances', ['no_rawat' => $two], 'khanza');
    $page->call('prepareCall', 'next')->assertSet('callSelection.visit', $three)->call('confirmCall', 'tidak_hadir')
        ->call('prepareCall', 'skipped')->assertSet('callSelection.visit', $two)->call('cancelCall');
    Http::assertSent(fn (Request $request): bool => $request['nomorkartu'] === '0000000000003' && $request['status'] === 2);
    $this->assertDatabaseHas('antrean_fktp_attendances', [
        'no_rawat' => $three, 'waktu_hadir' => null,
        'waktu_tidak_hadir' => '2026-11-30 09:00:01', 'waktu_payload' => now()->getTimestampMs(),
    ], 'khanza');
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

test('an existing FKTP attendance prevents another Antrol request even without a call ledger', function () {
    Http::fake();
    $attendance = [
        'no_rawat' => '2026/11/30/000001', 'waktu_hadir' => '2026-11-30 08:55:00',
        'waktu_tidak_hadir' => null, 'waktu_payload' => now()->subMinutes(5)->getTimestampMs(),
    ];
    DB::connection('khanza')->table('antrean_fktp_attendances')->insert($attendance);

    expect(app(CallOutpatientQueue::class)->handle('direct', 'D1', 'UMU', $attendance['no_rawat'], 'tidak_hadir', 1, null))
        ->toContain('sudah pernah');

    Http::assertNothingSent();
    $this->assertDatabaseHas('antrean_fktp_attendances', $attendance, 'khanza');
});

test('Next starts without a radio selection and follows today’s registration numbers within the queue', function () {
    Http::fake(['https://antrol.example.test/*' => Http::response(['metadata' => ['code' => 200, 'message' => 'OK']])]);
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $db = DB::connection('khanza');
    $one = '2026/11/30/000001';
    $two = '2026/11/30/000002';
    $three = '2026/11/30/000003';
    $db->table('reg_periksa')->where('no_rawat', $one)->update(['no_reg' => 'DR-10']);
    $db->table('reg_periksa')->where('no_rawat', $two)->update(['no_reg' => 'DR-2']);
    $db->table('reg_periksa')->where('no_rawat', $three)->update(['no_reg' => 'DR-02']);
    $db->table('antripoli')->insert([
        'kd_dokter' => 'D1', 'kd_poli' => 'UMU', 'tanggal' => '2026-11-29',
        'no_rawat' => $one, 'noReg' => 'DR-10', 'status' => '0',
    ]);
    $db->table('antripoli')->insert([
        'kd_dokter' => 'D2', 'kd_poli' => 'UMU', 'tanggal' => '2026-11-29',
        'no_rawat' => '2026/11/29/000002', 'noReg' => 'AB-01', 'status' => '0',
    ]);
    $db->table('outpatient_queue_calls')->insert([
        'no_rawat' => $two, 'queue_date' => '2026-11-30', 'kd_dokter' => 'D1', 'kd_poli' => 'UMU',
        'status' => 'hadir', 'bpjs_outcome' => 'success', 'called_at' => '2026-11-30 08:00:00',
    ]);

    $page = Livewire::test('rawat-jalan.queue')
        ->call('prepareCall', 'direct')->assertHasErrors('queueCall')->assertSet('callSelection', null)
        ->call('prepareCall', 'next')->assertSet('callSelection.visit', $two)
        ->call('confirmCall', 'hadir');
    Http::assertSentCount(1);
    $this->assertDatabaseHas('antripoli', ['kd_dokter' => 'D1', 'tanggal' => '2026-11-30', 'no_rawat' => $two], 'khanza');
    $this->assertDatabaseMissing('antripoli', ['kd_dokter' => 'D1', 'tanggal' => '2026-11-29'], 'khanza');
    $this->assertDatabaseHas('antripoli', ['kd_dokter' => 'D2', 'tanggal' => '2026-11-29'], 'khanza');

    $page->call('prepareCall', 'next')->assertSet('callSelection.visit', $three)
        ->call('confirmCall', 'skip')
        ->call('prepareCall', 'next')->assertSet('callSelection.visit', $one)
        ->call('cancelCall')
        ->set('selectedVisit', $three)
        ->call('prepareCall', 'direct')->assertSet('callSelection.visit', $three);
});

test('a signed-in doctor uses Next across clinics regardless of visible rows', function (): void {
    config(['simrs.khanza_auth.enabled' => true]);
    Http::fake(['https://antrol.example.test/*' => Http::response(['metadata' => ['code' => 200, 'message' => 'OK']])]);
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D1']));
    $db = DB::connection('khanza');
    $one = '2026/11/30/000001';
    $two = '2026/11/30/000002';
    $three = '2026/11/30/000003';
    $db->table('poliklinik')->insert(['kd_poli' => 'ALT', 'nm_poli' => 'Poli Lain', 'status' => '1']);
    $db->table('maping_poliklinik_pcare')->insert(['kd_poli_rs' => 'ALT', 'kd_poli_pcare' => '002', 'panggil_poli' => '1', 'polisakit' => 'true']);
    $db->table('reg_periksa')->where('no_rawat', $two)->update(['kd_poli' => 'ALT', 'stts' => 'Sudah']);
    $db->table('reg_periksa')->where('no_rawat', $three)->update(['kd_dokter' => 'D2']);
    $four = '2026/11/30/000004';
    $db->table('reg_periksa')->insert(array_replace((array) $db->table('reg_periksa')->where('no_rawat', $two)->first(), [
        'no_rawat' => $four, 'no_reg' => 'DR-004',
    ]));
    $db->table('antrean_fktp_attendances')->insert(['no_rawat' => $four, 'waktu_hadir' => now('Asia/Jakarta')]);

    $page = Livewire::test('rawat-jalan.queue')->set('filterSearch', 'Tidak ada hasil')
        ->call('prepareCall', 'next')->assertSet('callSelection.visit', $one)
        ->call('confirmCall', 'hadir')
        ->call('prepareCall', 'next')->assertSet('callSelection.visit', $two)->assertSet('callSelection.clinic', 'ALT')
        ->call('confirmCall', 'hadir');
    $this->assertDatabaseMissing('antripoli', ['no_rawat' => $one], 'khanza');
    $this->assertDatabaseHas('antripoli', ['no_rawat' => $two, 'kd_dokter' => 'D1', 'kd_poli' => 'ALT'], 'khanza');
    $page->call('prepareCall', 'next')->assertSet('callSelection.visit', $four)->call('confirmCall', 'hadir');
    $this->assertDatabaseHas('antripoli', ['no_rawat' => $four, 'kd_dokter' => 'D1', 'kd_poli' => 'ALT'], 'khanza');
    $page->call('prepareCall', 'next')->assertSet('callSelection', null)->assertHasNoErrors('queueCall')
        ->assertDispatched('toast-show', slots: [
            'text' => 'Tidak ada pasien yang bisa dipanggil pada antrean ini.', 'heading' => 'Antrean kosong',
        ]);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request['nomorkartu'] === '0000000000002' && $request['kodepoli'] === '002');
});

test('calling skips visits whose clinic mapping does not enable calls', function (): void {
    $db = DB::connection('khanza');
    $visit = '2026/11/30/000002';
    $db->table('reg_periksa')->where('no_rawat', $visit)->update(['kd_poli' => 'ALT']);
    $db->table('maping_poliklinik_pcare')->where('kd_poli_rs', 'UMU')->update(['panggil_poli' => '0']);
    $db->table('maping_poliklinik_pcare')->insert([
        ['kd_poli_rs' => 'ALT', 'kd_poli_pcare' => '002', 'panggil_poli' => '1', 'polisakit' => 'true'],
        ['kd_poli_rs' => 'ONL', 'kd_poli_pcare' => '003', 'panggil_poli' => '1', 'polisakit' => 'false'],
    ]);
    $db->table('reg_periksa')->where('no_rawat', '2026/11/30/000003')->update(['kd_poli' => 'ONL']);

    $queue = app(CallOutpatientQueue::class);
    expect($queue->announce('direct', 'D1', 'UMU', '2026/11/30/000001'))->toBeNull()
        ->and($queue->announce('direct', 'D1', 'ONL', '2026/11/30/000003'))->toBeNull()
        ->and($queue->announce('next', 'D1', null, null)?->no_rawat)->toBe($visit);
    $this->assertDatabaseCount('outpatient_queue_calls', 1, 'khanza');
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
        ->assertSee('Aktifkan suara')->assertDontSee('Cari modul')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->getJson($feed)->assertOk()
        ->assertJsonPath('latest.number', 'DR-003')->assertJsonPath('latest.patient', 'Pasien Uji 3')
        ->assertJsonPath('latest.clinic', 'Poli Umum')->assertJsonPath('recent.0.number', 'DR-002')
        ->assertJsonPath('recent.1.number', 'DR-001')->assertDontSee('0000000000003');
});

test('the display redirect and signed feed work when the app is served in a subfolder', function () {
    $page = URL::signedRoute('rawat-jalan.queue-display.public', absolute: false);
    $feed = URL::signedRoute('rawat-jalan.queue-display.data', absolute: false);
    $base = '/simrs-web/public';
    $origin = 'http://simrs.test';

    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->withServerVariables([
            'SCRIPT_NAME' => $base.'/index.php',
            'SCRIPT_FILENAME' => public_path('index.php'),
        ]);

    $this->get($origin.$base.'/rawat-jalan/display-antrean')
        ->assertRedirect($origin.$base.$page);
    $this->get($origin.$base.$page)->assertOk()
        ->assertSee('const stateUrl = '.Js::from($origin.$base.$feed)->toHtml(), escape: false);
    $this->getJson($origin.$base.$feed)->assertOk();
});
