<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

test('registration operators can search sent PCare queues and delete one confirmed local record', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 26)->setTime(9, 0));
    $operator = User::factory()->create();
    config(['simrs.registration_operator_ids' => [$operator->id]]);
    $this->actingAs($operator);
    $schema = Schema::connection('khanza');
    $schema->create('antrean_terkirim_bpjs', function (Blueprint $table): void {
        $table->id();
        $table->string('no_rawat');
        $table->dateTime('tgl_kirim');
        $table->integer('status_code')->nullable();
        $table->text('response')->nullable();
        $table->string('message')->nullable();
        $table->string('worker_state')->nullable();
    });
    $schema->create('reg_periksa', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->string('no_rkm_medis');
    });
    $schema->create('pasien', function (Blueprint $table): void {
        $table->string('no_rkm_medis')->primary();
        $table->string('nm_pasien');
    });
    $db = DB::connection('khanza');
    $visit = '2026/11/26/000001';
    $otherVisit = '2026/11/26/000002';
    $db->table('reg_periksa')->insert([
        ['no_rawat' => $visit, 'no_rkm_medis' => '000001'],
        ['no_rawat' => $otherVisit, 'no_rkm_medis' => '000002'],
    ]);
    $db->table('pasien')->insert([
        ['no_rkm_medis' => '000001', 'nm_pasien' => 'Pasien Anggrek'],
        ['no_rkm_medis' => '000002', 'nm_pasien' => 'Pasien Melati'],
    ]);
    $db->table('antrean_terkirim_bpjs')->insert([
        ['id' => 1, 'no_rawat' => $visit, 'tgl_kirim' => '2026-11-26 08:00:00', 'status_code' => 200],
        ['id' => 2, 'no_rawat' => $visit, 'tgl_kirim' => '2026-11-26 08:01:00', 'status_code' => 201],
        ['id' => 3, 'no_rawat' => $otherVisit, 'tgl_kirim' => '2026-11-26 08:02:00', 'status_code' => null],
        ['id' => 4, 'no_rawat' => $visit, 'tgl_kirim' => '2026-11-25 00:00:00', 'status_code' => 200],
        ['id' => 5, 'no_rawat' => $visit, 'tgl_kirim' => '2026-11-27 00:00:00', 'status_code' => 200],
    ]);
    $db->table('antrean_terkirim_bpjs')->where('id', 3)->update(['worker_state' => 'sending']);
    $messagePrefix = str_pad('Antrean diterima BPJS. ', 120, 'a');
    $db->table('antrean_terkirim_bpjs')->where('id', 1)->update([
        'message' => $messagePrefix.'Bagian ini dipotong',
        'response' => 'Payload respons lengkap',
    ]);

    $this->get(route('dashboard'))->assertOk()->assertSee('Antrean Terkirim PCare');
    $this->get(route('menu.show', 'antrean-terkirim-pcare'))->assertOk()->assertSee('Pasien Anggrek');

    $page = Livewire::test('menu.antrean-terkirim-pcare')
        ->assertSet('startDate', '2026-11-26')->assertSet('endDate', '2026-11-26')
        ->assertSee('Message')->assertSee($messagePrefix.'…')
        ->assertDontSee('Bagian ini dipotong')->assertDontSee('Payload respons lengkap')
        ->assertDontSee('2026-11-25 00:00:00')->assertDontSee('2026-11-27 00:00:00')
        ->set('startDate', '2026-11-25')->call('applyDates')->assertSee('2026-11-25 00:00:00')
        ->assertDontSee('2026-11-27 00:00:00')
        ->set('endDate', '2026-11-24')->call('applyDates')->assertHasErrors(['endDate' => 'after_or_equal'])
        ->set('startDate', '2026-11-26')->set('endDate', '2026-11-26')->call('applyDates')->assertHasNoErrors()
        ->assertSee('Pasien Melati')->assertSee('Sedang dikirim')
        ->call('confirmDeletion', 3)->assertSet('pendingDeletion', null)
        ->set('search', 'Anggrek')->assertSee('Pasien Anggrek')->assertDontSee('Pasien Melati')
        ->set('search', '%')->assertSee('Tidak ada catatan antrean')
        ->set('search', '000001')->assertSee('Pasien Anggrek')
        ->call('confirmDeletion', 2)->assertSee('Hapus catatan antrean?')
        ->call('cancelDeletion')->call('deleteQueue');
    $this->assertDatabaseHas('antrean_terkirim_bpjs', ['id' => 2], 'khanza');

    $page->call('confirmDeletion', 3)->call('deleteQueue');
    $this->assertDatabaseHas('antrean_terkirim_bpjs', ['id' => 3], 'khanza');

    $page->call('confirmDeletion', 2);
    $db->table('antrean_terkirim_bpjs')->where('id', 2)->update(['worker_state' => 'sending']);
    $page->call('deleteQueue');
    $this->assertDatabaseHas('antrean_terkirim_bpjs', ['id' => 2], 'khanza');

    $db->table('antrean_terkirim_bpjs')->where('id', 2)->update(['worker_state' => 'accepted']);
    $page->call('confirmDeletion', 2)->call('deleteQueue')->assertSet('pendingDeletion', null);
    $this->assertDatabaseMissing('antrean_terkirim_bpjs', ['id' => 2], 'khanza');
    $this->assertDatabaseHas('antrean_terkirim_bpjs', ['id' => 1], 'khanza');
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => $visit], 'khanza');
    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '000001'], 'khanza');
});

test('users outside registration cannot open the sent queue menu or component', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertOk()->assertDontSee('Antrean Terkirim PCare');
    $this->get(route('menu.show', 'antrean-terkirim-pcare'))->assertForbidden();
    Livewire::test('menu.antrean-terkirim-pcare')->assertForbidden();
});
