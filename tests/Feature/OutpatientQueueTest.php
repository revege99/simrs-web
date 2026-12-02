<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2026, 11, 25)->setTime(18, 15));
    $schema = Schema::connection('khanza');

    foreach ([
        'pasien' => ['no_rkm_medis', 'nm_pasien'],
        'dokter' => ['kd_dokter', 'nm_dokter'],
        'poliklinik' => ['kd_poli', 'nm_poli'],
        'penjab' => ['kd_pj', 'png_jawab'],
    ] as $name => [$key, $label]) {
        $schema->create($name, function (Blueprint $table) use ($key, $label): void {
            $table->string($key)->primary();
            $table->string($label);
            $table->string('status')->default('1');
        });
    }

    $schema->create('reg_periksa', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->string('no_reg');
        $table->date('tgl_registrasi');
        $table->time('jam_reg');
        $table->string('no_rkm_medis');
        $table->string('kd_dokter');
        $table->string('kd_poli');
        $table->string('kd_pj');
        $table->string('stts');
        $table->string('status_bayar');
        $table->string('status_lanjut');
    });

    $schema->create('registrasi_prolanis', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->string('peserta_prolanis')->nullable();
        $table->string('peserta_prb')->nullable();
    });
});

afterEach(function () {
    DB::purge('khanza');
});

function addOutpatientVisit(string $number, string $name, string $doctor, string $clinic = 'U01', string $date = '2026-11-26', string $care = 'Ralan'): void
{
    $khanza = DB::connection('khanza');
    $khanza->table('pasien')->insert(['no_rkm_medis' => $number, 'nm_pasien' => $name]);
    $khanza->table('reg_periksa')->insert([
        'no_rawat' => str_replace('-', '/', $date).'/'.$number,
        'no_reg' => 'AB-'.substr($number, -3),
        'tgl_registrasi' => $date,
        'jam_reg' => '08:30:00',
        'no_rkm_medis' => $number,
        'kd_dokter' => $doctor,
        'kd_poli' => $clinic,
        'kd_pj' => 'P01',
        'stts' => 'Belum',
        'status_bayar' => 'Belum Bayar',
        'status_lanjut' => $care,
    ]);
}

test('outpatient visits show matching participation data and remain visible without participation records', function () {
    $this->actingAs(User::factory()->create());
    addOutpatientVisit('000001', 'Pasien Prolanis Uji', 'D01');
    addOutpatientVisit('000002', 'Pasien Tanpa Program', 'D01');
    addOutpatientVisit('000003', 'Pasien Rawat Inap Uji', 'D01', care: 'Ranap');
    $khanza = DB::connection('khanza');
    $khanza->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Uji']);
    $khanza->table('poliklinik')->insert(['kd_poli' => 'U01', 'nm_poli' => 'Poli Uji']);
    $khanza->table('penjab')->insert(['kd_pj' => 'P01', 'png_jawab' => 'Penjamin Uji']);
    $khanza->table('registrasi_prolanis')->insert([
        'no_rawat' => '2026/11/26/000001',
        'peserta_prolanis' => 'Prolanis aktif',
        'peserta_prb' => 'PRB aktif',
    ]);

    $this->get(route('rawat-jalan.index'))->assertOk()->assertDontSee('Input Pasien')
        ->assertDontSee('Buka billing untuk No. RM');
    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->get(route('rawat-jalan.index'))->assertOk()
        ->assertSee(route('rawat-jalan.billing', ['tab' => 'tagihan', 'visit' => '2026/11/26/000001']));

    Livewire::test('rawat-jalan.queue')
        ->assertSee('Pasien Prolanis Uji')
        ->assertSee('Pasien Tanpa Program')
        ->assertDontSee('Pasien Rawat Inap Uji')
        ->assertSee('Dokter Uji')
        ->assertSee('Poli Uji')
        ->assertSee('Penjamin Uji')
        ->assertSee('Belum Bayar')
        ->assertSee('Prolanis aktif')
        ->assertSee('PRB aktif')
        ->assertSee('Batalkan antrean BPJS')
        ->assertSee('Kamar Inap');
});

test('outpatient search is live while the date, doctor and clinic filters wait for submission', function () {
    $this->actingAs(User::factory()->create());
    addOutpatientVisit('000001', 'Pasien Hari Ini', 'D01');
    addOutpatientVisit('000002', 'Pasien Lama', 'D02', 'U02', '2026-11-25');
    addOutpatientVisit('000003', 'Pasien Poli Lain', 'D02', 'U01', '2026-11-25');

    Livewire::test('rawat-jalan.queue')
        ->assertSet('filterStartDate', '2026-11-26')
        ->assertSee('Pasien Hari Ini')
        ->assertDontSee('Pasien Lama')
        ->set('filterStartDate', '2026-11-25')
        ->set('filterDoctorCode', 'D02')
        ->set('filterClinicCode', 'U02')
        ->set('filterSearch', 'pasien lama')
        ->assertDontSee('Pasien Lama')
        ->call('applyVisitFilters')
        ->assertSee('Pasien Lama')
        ->set('filterSearch', '')
        ->assertSee('Pasien Lama')
        ->assertDontSee('Pasien Hari Ini')
        ->assertDontSee('Pasien Poli Lain');
});

test('a Khanza doctor cannot switch the outpatient list to another doctor', function () {
    config(['simrs.khanza_auth.enabled' => true]);
    $doctor = User::factory()->create([
        'name' => 'Dokter Sendiri',
        'khanza_identity' => hash('sha256', 'fixture-outpatient-doctor'),
        'khanza_doctor_code' => 'D01',
    ]);
    addOutpatientVisit('000001', 'Pasien Dokter Sendiri', 'D01');
    addOutpatientVisit('000002', 'Pasien Dokter Lain', 'D02');

    Livewire::actingAs($doctor)->test('rawat-jalan.queue')
        ->assertSet('filterDoctorCode', 'D01')
        ->assertSee('Pasien Dokter Sendiri')
        ->assertDontSee('Pasien Dokter Lain')
        ->assertDontSee('Semua dokter')
        ->set('filterDoctorCode', 'D02')
        ->call('applyVisitFilters')
        ->assertSet('filterDoctorCode', 'D01')
        ->assertDontSee('Pasien Dokter Lain');
});
