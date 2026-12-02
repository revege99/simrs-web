<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $schema = Schema::connection('khanza');
    foreach ([
        'dokter' => ['kd_dokter', 'nm_dokter', 'status'],
        'poliklinik' => ['kd_poli', 'nm_poli', 'status'],
        'maping_poli_bpjs' => ['kd_poli_rs', 'kd_poli_bpjs', 'nm_poli_bpjs'],
    ] as $name => $columns) {
        $schema->create($name, function (Blueprint $table) use ($columns): void {
            foreach ($columns as $column) {
                $table->string($column);
            }
        });
    }
    $schema->create('jadwal', function (Blueprint $table): void {
        $table->string('kd_dokter');
        $table->string('hari_kerja');
        $table->time('jam_mulai');
        $table->time('jam_selesai');
        $table->integer('kuota');
        $table->string('kd_poli');
        $table->primary(['kd_dokter', 'hari_kerja', 'jam_mulai']);
    });
    $db = DB::connection('khanza');
    $db->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Uji', 'status' => '1']);
    $db->table('poliklinik')->insert(['kd_poli' => 'P01', 'nm_poli' => 'Poli Khanza Uji', 'status' => '1']);
    $db->table('maping_poli_bpjs')->insert(['kd_poli_rs' => 'P01', 'kd_poli_bpjs' => '001', 'nm_poli_bpjs' => 'Poli Uji']);
});

afterEach(function () {
    DB::purge('khanza');
});

test('an authorized user saves a local practice schedule and overlapping schedules are rejected', function () {
    $url = route('menu.show', 'jadwal-praktik');
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->get($url)->assertOk()->assertSee('Jadwal Praktik Dokter')->assertSee('BPJS 001');

    $page = Livewire::test('menu.practice-schedule')
        ->set('doctor', 'D01')->set('day', 'SENIN')->set('startsAt', '08:00')
        ->set('endsAt', '10:00')->set('quota', '30')->set('clinic', 'P01')
        ->call('confirmScheduleSave')->assertSet('pendingAction', 'save');
    $this->assertDatabaseCount('jadwal', 0, 'khanza');
    $page->call('saveSchedule')->assertHasNoErrors();
    $this->assertDatabaseHas('jadwal', [
        'kd_dokter' => 'D01', 'hari_kerja' => 'SENIN', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00',
        'kuota' => 30, 'kd_poli' => 'P01',
    ], 'khanza');
    $page->set('day', 'SENIN')->set('startsAt', '09:00')->set('endsAt', '11:00')->set('quota', '10')
        ->call('confirmScheduleSave')->call('saveSchedule')->assertHasErrors('startsAt');
    $this->assertDatabaseCount('jadwal', 1, 'khanza');
    $page->call('selectSchedule', 'D01', 'SENIN', '08:00:00')
        ->assertSet('quota', '30')
        ->set('quota', '25')->call('confirmScheduleSave')->assertSet('pendingAction', 'update');
    $this->assertDatabaseHas('jadwal', ['kd_dokter' => 'D01', 'kuota' => 30], 'khanza');
    $page->call('updateSchedule')->assertHasNoErrors();
    $this->assertDatabaseHas('jadwal', ['kd_dokter' => 'D01', 'kuota' => 25], 'khanza');

    DB::connection('khanza')->table('jadwal')->insert([
        ['kd_dokter' => 'D01', 'hari_kerja' => 'SELASA', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00', 'kuota' => 10, 'kd_poli' => 'P01'],
        ['kd_dokter' => 'D01', 'hari_kerja' => 'RABU', 'jam_mulai' => '08:00:00', 'jam_selesai' => '10:00:00', 'kuota' => 10, 'kd_poli' => 'P01'],
    ]);
    $page->call('selectSchedule', 'D01', 'RABU', '08:00:00')
        ->set('checkedSchedules', ['["D01","SENIN","08:00:00"]', '["D01","SELASA","08:00:00"]'])
        ->call('confirmScheduleDeletion')->assertSee('Hapus 2 jadwal yang dicentang')
        ->call('deleteSchedule')->assertHasNoErrors();
    $this->assertDatabaseCount('jadwal', 1, 'khanza');
    $this->assertDatabaseHas('jadwal', ['hari_kerja' => 'RABU'], 'khanza');
});

test('the dated Antrol lookup decodes clinics, fetches schedules per clinic and logs both calls', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    foreach (['antrol_url' => 'https://antrol.example.test/antreanfktp/', 'consumer_id' => '1234',
        'secret_key' => 'fixture-secret', 'antrol_user_key' => 'antrol-fixture-key'] as $name => $value) {
        DB::table('bridging_settings')->insert(['name' => $name, 'encrypted_value' => Crypt::encryptString($value), 'updated_at' => now()]);
    }
    Http::preventStrayRequests();
    Http::fake(function (Request $request) {
        if (str_contains($request->url(), '/ref/dokter/')) {
            return Http::response(['metadata' => ['code' => 200], 'response' => [
                ['kodedokter' => '3539', 'namadokter' => 'Dokter Antrol Uji', 'jampraktek' => '08:00-10:00', 'kapasitas' => 35],
            ]]);
        }

        $timestamp = $request->header('x-timestamp')[0];
        $key = hash('sha256', '1234fixture-secret'.$timestamp, true);
        $compressed = 'NobwRA1g9gJgpgBygGwJZgFxgAzYIxgA0YAdgIYC2ZSamYACiqgAQCqAVusRDAM4CuAI14I4vVGTS86uAsRIUBw0eMmppWVhX4UwAXwC6QA';
        $encrypted = openssl_encrypt($compressed, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($key, 0, 16));

        return Http::response(['metadata' => ['code' => 200], 'response' => base64_encode($encrypted)]);
    });
    Livewire::test('menu.practice-schedule')->set('date', '2026-11-26')->call('fetchClinics')
        ->assertHasNoErrors()->assertSet('antrolResult.outcome', 'success')->assertSee('Dokter Antrol Uji')
        ->assertSeeTextInOrder(['Kode Unit', 'Nama Unit', 'Kode Dokter', 'Nama Dokter', 'Jam Praktik', 'Kapasitas'])
        ->assertSet('antrolResult.doctors.0.unit_code', '001')
        ->assertSet('antrolResult.doctors.0.unit_name', 'Poli Uji')
        ->assertSet('antrolResult.doctors.0.capacity', '35');
    Http::assertSent(function (Request $request): bool {
        $timestamp = $request->header('x-timestamp')[0];

        return $request->method() === 'GET' && $request->body() === ''
            && $request->url() === 'https://antrol.example.test/antreanfktp/ref/poli/tanggal/2026-11-26'
            && $request->hasHeader('x-cons-id', '1234') && $request->hasHeader('user_key', 'antrol-fixture-key')
            && $request->hasHeader('x-signature', base64_encode(hash_hmac('sha256', '1234&'.$timestamp, 'fixture-secret', true)))
            && ! $request->hasHeader('x-authorization');
    });
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://antrol.example.test/antreanfktp/ref/dokter/kodepoli/001/tanggal/2026-11-26'
        && $request->hasHeader('user_key', 'antrol-fixture-key') && ! $request->hasHeader('x-authorization'));
    Http::assertSentCount(2);
    $this->assertDatabaseHas('bridging_logs', ['service' => 'Antrol', 'operation' => 'Referensi Poli', 'outcome' => 'success']);
    $this->assertDatabaseHas('bridging_logs', ['service' => 'Antrol', 'operation' => 'Referensi Jadwal Dokter', 'outcome' => 'success']);
});
