<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

test('authorized staff can look up all three PCare histories without a current registration', function (): void {
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01']));
    $schema = Schema::connection('khanza');
    $schema->create('pasien', function (Blueprint $table): void {
        $table->string('no_rkm_medis')->primary();
        $table->string('nm_pasien');
        foreach (['no_peserta', 'no_ktp', 'alamat', 'tmp_lahir', 'tgl_lahir', 'nm_ibu'] as $column) {
            $table->string($column)->nullable();
        }
    });
    $db = DB::connection('khanza');
    $db->table('pasien')->insert([
        ['no_rkm_medis' => '000001', 'nm_pasien' => 'Pasien Anggrek'],
        ['no_rkm_medis' => '000002', 'nm_pasien' => 'Pasien Melati'],
    ]);
    $db->table('pasien')->where('no_rkm_medis', '000001')->update([
        'no_peserta' => '0000000000001', 'no_ktp' => '1111111111111111', 'alamat' => 'Alamat Uji',
        'tmp_lahir' => 'Kota Uji', 'tgl_lahir' => '1990-01-01', 'nm_ibu' => 'Nama Ibu Uji',
    ]);
    foreach (['pcare_kunjungan_umum' => 'UMUM-UJI', 'pcare_rujuk_subspesialis' => 'SUB-UJI', 'pcare_rujuk_khusus' => 'KHUSUS-UJI'] as $table => $identifier) {
        $schema->create($table, function (Blueprint $table): void {
            foreach (['no_rawat', 'no_rkm_medis', 'noKunjungan', 'tglDaftar', 'nmPoli'] as $column) {
                $table->string($column);
            }
        });
        $db->table($table)->insert([
            ['no_rawat' => '2026/11/26/000001', 'no_rkm_medis' => '000001', 'noKunjungan' => $identifier, 'tglDaftar' => '2026-11-26', 'nmPoli' => 'Poli Uji'],
            ['no_rawat' => '2026/11/26/000002', 'no_rkm_medis' => '000002', 'noKunjungan' => 'RIWAYAT-PASIEN-LAIN', 'tglDaftar' => '2026-11-26', 'nmPoli' => 'Poli Uji'],
        ]);
    }
    $schema->create('pcare_pendaftaran', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->string('kdTkp');
    });
    $db->table('pcare_pendaftaran')->insert(['no_rawat' => '2026/11/26/000001', 'kdTkp' => '10 Rawat Jalan']);

    $this->get(route('dashboard'))->assertOk()->assertSee('Cek Kunjungan');
    $this->get(route('menu.show', 'cek-kunjungan'))->assertOk()->assertSee('Cari kunjungan');

    Livewire::test('menu.cek-kunjungan')
        ->assertDontSee('UMUM-UJI')
        ->call('openPatientPicker')->assertSee('Pasien Melati')
        ->assertSeeInOrder(['No. Kartu', 'NIK', 'Alamat', 'Tempat Lahir', 'Tgl. Lahir', 'Nama Ibu'])
        ->assertSeeInOrder(['0000000000001', '1111111111111111', 'Alamat Uji', 'Kota Uji', '1990-01-01', 'Nama Ibu Uji'])
        ->set('patientSearch', 'Anggrek')->assertSee('Pasien Anggrek')->assertDontSee('Pasien Melati')
        ->call('selectPatient', '000001')
        ->assertSet('medicalRecordNumber', '000001')->assertSet('patientName', 'Pasien Anggrek')
        ->assertSet('patientPickerOpen', false)->assertDontSee('UMUM-UJI')
        ->call('searchVisits')->assertHasNoErrors()
        ->assertSee('UMUM-UJI')->assertSee('SUB-UJI')->assertSee('KHUSUS-UJI')->assertSee('10 Rawat Jalan')
        ->assertDontSee('RIWAYAT-PASIEN-LAIN')->assertDontSee('Cetak rujukan')
        ->set('medicalRecordNumber', '000002')->assertDontSee('UMUM-UJI')
        ->call('searchVisits')->assertSet('patientName', 'Pasien Melati')->assertSee('RIWAYAT-PASIEN-LAIN')
        ->set('medicalRecordNumber', '000999')->call('searchVisits')->assertHasErrors('medicalRecordNumber')
        ->assertDontSee('RIWAYAT-PASIEN-LAIN');
});

test('users without PCare access cannot open Cek Kunjungan', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertOk()->assertDontSee('Cek Kunjungan');
    $this->get(route('menu.show', 'cek-kunjungan'))->assertForbidden();
    Livewire::test('menu.cek-kunjungan')->assertForbidden();
});
