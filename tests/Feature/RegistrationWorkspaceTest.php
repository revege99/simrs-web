<?php

use App\Actions\ManageRegistrationPatients;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2026, 11, 24)->setTime(18, 15));
    $schema = Schema::connection('khanza');
    $schema->create('pasien', function (Blueprint $table) {
        $table->string('no_rkm_medis')->primary();
        $table->string('nm_pasien');
        $table->string('namakeluarga');
        $table->string('no_peserta');
        $table->string('no_ktp')->nullable();
        $table->string('alamat')->nullable();
        $table->string('tmp_lahir')->nullable();
        $table->date('tgl_lahir')->nullable();
        $table->date('tgl_daftar')->nullable();
        $table->string('nm_ibu')->nullable();
        $table->string('keluarga')->nullable();
        $table->unsignedInteger('kd_kel')->nullable();
        $table->unsignedInteger('kd_kec')->nullable();
        $table->unsignedInteger('kd_kab')->nullable();
        $table->string('kd_pj');
    });
    foreach ([
        'dokter' => ['kd_dokter', 'nm_dokter'],
        'poliklinik' => ['kd_poli', 'nm_poli'],
        'penjab' => ['kd_pj', 'png_jawab'],
    ] as $name => [$key, $label]) {
        $schema->create($name, function (Blueprint $table) use ($key, $label) {
            $table->string($key)->primary();
            $table->string($label);
            $table->string('status')->default('1');
            if ($key === 'kd_poli') {
                $table->decimal('registrasi')->default(0);
                $table->decimal('registrasilama')->default(0);
            }
        });
    }
    $schema->create('reg_periksa', function (Blueprint $table) {
        $table->string('no_rawat')->primary();
        $table->string('no_reg');
        $table->date('tgl_registrasi');
        $table->time('jam_reg');
        $table->string('no_rkm_medis');
        $table->string('kd_dokter');
        $table->string('kd_poli');
        $table->string('kd_pj');
        $table->string('stts');
        $table->string('p_jawab')->nullable();
        $table->string('almt_pj')->nullable();
        $table->string('hubunganpj')->nullable();
        $table->decimal('biaya_reg')->nullable();
        $table->string('stts_daftar')->nullable();
        $table->string('status_lanjut')->nullable();
        $table->unsignedInteger('umurdaftar')->nullable();
        $table->string('sttsumur')->nullable();
        $table->string('status_bayar')->nullable();
        $table->string('status_poli')->nullable();
    });
    $schema->create('kamar_inap', function (Blueprint $table) {
        $table->string('no_rawat');
        $table->string('stts_pulang');
    });
    $schema->create('billing', function (Blueprint $table) {
        $table->string('no_rawat');
    });
    $schema->create('catatan_uji', function (Blueprint $table) {
        $table->string('no_rawat');
        $table->foreign('no_rawat')->references('no_rawat')->on('reg_periksa')->cascadeOnDelete()->cascadeOnUpdate();
    });
    foreach ([
        'kelurahan' => ['kd_kel', 'nm_kel'],
        'kecamatan' => ['kd_kec', 'nm_kec'],
        'kabupaten' => ['kd_kab', 'nm_kab'],
    ] as $name => [$key, $label]) {
        $schema->create($name, function (Blueprint $table) use ($key, $label) {
            $table->unsignedInteger($key)->primary();
            $table->string($label);
        });
    }
    $schema->create('maping_dokter_kode', function (Blueprint $table) {
        $table->string('kd_dokter')->primary();
        $table->string('kode_prefix')->nullable();
    });
});

afterEach(function () {
    DB::purge('khanza');
});

function addRegistrationPatient(string $number, string $name): void
{
    DB::connection('khanza')->table('pasien')->insert([
        'no_rkm_medis' => $number,
        'nm_pasien' => $name,
        'namakeluarga' => 'Keluarga '.$name,
        'kd_pj' => 'P01',
        'no_peserta' => '000123'.$number,
    ]);
}

test('authorized staff can create a general patient in the picker and confirm deletion', function (array $profile) {
    $operator = User::factory()->create($profile);
    config(['simrs.registration_operator_ids' => $profile === [] ? [$operator->id] : []]);
    $this->actingAs($operator);
    $db = DB::connection('khanza');
    $schema = $db->getSchemaBuilder();
    $schema->table('pasien', function (Blueprint $table): void {
        foreach (['jk', 'no_tlp', 'gol_darah', 'pekerjaan', 'stts_nikah', 'agama', 'umur', 'pnd', 'kd_prop',
            'pekerjaanpj', 'alamatpj', 'kelurahanpj', 'kecamatanpj', 'kabupatenpj', 'propinsipj',
            'perusahaan_pasien', 'suku_bangsa', 'bahasa_pasien', 'cacat_fisik', 'email', 'nip'] as $column) {
            $table->string($column)->nullable();
        }
    });
    $schema->create('kiosk_configurations', fn (Blueprint $table) => $table->id());
    $schema->create('set_no_rkm_medis', fn (Blueprint $table) => $table->string('no_rkm_medis'));
    $db->table('set_no_rkm_medis')->insert(['no_rkm_medis' => '000001']);
    foreach ([
        'propinsi' => ['kd_prop', 'nm_prop', 1],
        'perusahaan_pasien' => ['kode_perusahaan', 'nama_perusahaan', '-'],
        'suku_bangsa' => ['id', 'nama_suku_bangsa', 1],
        'bahasa_pasien' => ['id', 'nama_bahasa', 1],
        'cacat_fisik' => ['id', 'nama_cacat', 1],
    ] as $name => [$key, $label, $value]) {
        $schema->create($name, function (Blueprint $table) use ($key, $label): void {
            $table->string($key)->primary();
            $table->string($label);
        });
        $db->table($name)->insert([$key => $value, $label => '-']);
    }
    foreach (['kelurahan' => 'kel', 'kecamatan' => 'kec', 'kabupaten' => 'kab'] as $name => $suffix) {
        $db->table($name)->insert(['kd_'.$suffix => 1, 'nm_'.$suffix => '-']);
    }
    $db->table('penjab')->insert(['kd_pj' => 'UMU', 'png_jawab' => 'Umum']);
    $db->table('propinsi')->insert(['kd_prop' => 2, 'nm_prop' => 'SUMATERA UTARA']);
    Http::preventStrayRequests();
    $regionApi = 'https://www.emsifa.com/api-wilayah-indonesia/api/';
    Http::fake([
        $regionApi.'provinces.json' => Http::response([['id' => '12', 'name' => 'SUMATERA UTARA'], ['id' => '13', 'name' => 'SUMATERA BARAT']]),
        $regionApi.'regencies/12.json' => Http::response([['id' => '1216', 'name' => 'HUMBANG HASUNDUTAN']]),
        $regionApi.'regencies/13.json' => Http::response([['id' => '1301', 'name' => 'KEPULAUAN MENTAWAI']]),
        $regionApi.'districts/1216.json' => Http::response([['id' => '1216030', 'name' => 'LINTONG NIHUTA']]),
        $regionApi.'villages/1216030.json' => Http::response([['id' => '1216030001', 'name' => 'SIBUNTUON']]),
    ]);

    $picker = Livewire::test('registrasi.workspace')
        ->call('openPatientSearch')
        ->assertSee('Input RM Baru')->assertSee('Hapus')
        ->call('beginPatientForm')
        ->assertStatus(200)
        ->assertNotDispatched('toast-show')
        ->assertSet('patientFormOpen', true)
        ->assertSet('patientForm.no_rkm_medis', '00-00-02')
        ->call('savePatient')
        ->assertDispatched('toast-show')
        ->assertHasNoErrors()
        ->set('patientForm.no_rkm_medis', '00-00-08')
        ->set('patientForm.nm_pasien', 'Pasien Umum Uji')
        ->set('patientForm.jk', 'P')
        ->set('patientForm.tgl_lahir', '1992-05-01')
        ->set('patientForm.kd_pj', 'UMU')
        ->assertSee('SUMATERA UTARA')
        ->assertDontSee('HUMBANG HASUNDUTAN')
        ->set('patientRegionIds.provinces', '12')
        ->assertSee('HUMBANG HASUNDUTAN')
        ->call('savePatient')
        ->assertDispatched('toast-show', dataset: ['variant' => 'danger'])
        ->assertSet('patientFormOpen', true)
        ->set('patientRegionIds.regencies', '1216')
        ->set('patientRegionIds.districts', '1216030')
        ->set('patientRegionIds.villages', '1216030001')
        ->set('patientRegionIds.provinces', '13')
        ->assertSet('patientRegionIds', ['provinces' => '13'])
        ->assertSee('KEPULAUAN MENTAWAI')
        ->assertDontSee('HUMBANG HASUNDUTAN')
        ->set('patientRegionIds.provinces', '12')
        ->set('patientRegionIds.regencies', '1216')
        ->set('patientRegionIds.districts', '1216030')
        ->set('patientRegionIds.villages', '1216030001')
        ->set('patientForm.alamatpj', 'Alamat lama P.J.')
        ->set('usePatientAddressForGuarantor', true)
        ->set('patientForm.alamat', 'Jl. Pasien Uji')
        ->call('savePatient')
        ->assertDispatched('toast-show', function (string $event, array $params): bool {
            expect($params['slots']['text'])->toBe('No. Rekam Medis 00-00-08');

            return true;
        })
        ->assertSet('patientFormOpen', false)
        ->assertSet('patientSearchOpen', true)
        ->assertSet('patientSearch', '00-00-08')
        ->assertSet('medicalRecordNumber', '00-00-08')
        ->assertSet('payerCode', 'UMU')
        ->assertSee('Pasien Umum Uji');
    expect($db->table('pasien')->where('no_rkm_medis', '00-00-08')->exists())->toBeTrue();
    expect((int) $db->table('pasien')->where('no_rkm_medis', '00-00-08')->value('kd_prop'))->toBe(2);
    $this->assertDatabaseHas('pasien', [
        'no_rkm_medis' => '00-00-08', 'alamatpj' => 'Jl. Pasien Uji', 'propinsipj' => 'SUMATERA UTARA',
        'kabupatenpj' => 'HUMBANG HASUNDUTAN', 'kecamatanpj' => 'LINTONG NIHUTA', 'kelurahanpj' => 'SIBUNTUON',
    ], 'khanza');

    if ($profile === [] || isset($profile['khanza_doctor_code'])) {
        $schema->create('rekam_medis_terkait', function (Blueprint $table): void {
            $table->string('rm');
            $table->foreign('rm')->references('no_rkm_medis')->on('pasien')->cascadeOnUpdate();
        });
        $schema->create('pcare_pendaftaran', fn (Blueprint $table) => $table->string('no_rkm_medis'));
        $db->table('rekam_medis_terkait')->insert(['rm' => '00-00-08']);
        $db->table('pcare_pendaftaran')->insert(['no_rkm_medis' => '00-00-08']);
        addRegistrationPatient('000010', 'Pasien dengan nomor terpakai');
        $picker->assertSee('Aksi pasien 00-00-08')
            ->call('beginPatientForm', '00-00-08')
            ->assertSet('patientForm.nm_pasien', 'Pasien Umum Uji')
            ->assertSee('SIBUNTUON')
            ->set('patientForm.nm_pasien', 'Nama Diperbarui')
            ->set('patientForm.no_rkm_medis', '00-00-10')
            ->call('savePatient')->assertDispatched('toast-show')->assertSet('patientFormOpen', true)
            ->set('patientForm.no_rkm_medis', '00-00-09')
            ->call('savePatient')
            ->assertSet('patientName', 'Nama Diperbarui')
            ->assertSet('medicalRecordNumber', '00-00-09');
        $this->assertDatabaseHas('rekam_medis_terkait', ['rm' => '00-00-09'], 'khanza');
        $this->assertDatabaseHas('pcare_pendaftaran', ['no_rkm_medis' => '00-00-09'], 'khanza');
        $this->assertDatabaseMissing('pasien', ['no_rkm_medis' => '00-00-08'], 'khanza');
        $db->table('rekam_medis_terkait')->delete();
        $db->table('pcare_pendaftaran')->delete();
        $picker->call('beginPatientForm', '00-00-09')->set('patientForm.no_rkm_medis', '00-00-08')
            ->call('savePatient')->assertSet('medicalRecordNumber', '00-00-08');
    } else {
        Livewire::test('registrasi.workspace')->call('openPatientSearch')->call('beginPatientForm', '00-00-08')->assertForbidden();
    }

    $schema->create('catatan_pasien_uji', function (Blueprint $table): void {
        $table->string('rm');
        $table->foreign('rm')->references('no_rkm_medis')->on('pasien')->cascadeOnDelete();
    });
    $db->table('catatan_pasien_uji')->insert(['rm' => '00-00-08']);
    $picker->set('checkedPatients', ['00-00-08'])
        ->call('confirmPatientDeletion')
        ->assertSee('Konfirmasi hapus pasien')
        ->call('deletePatients')
        ->assertDispatched('toast-show');
    expect($db->table('pasien')->where('no_rkm_medis', '00-00-08')->exists())->toBeTrue();

    $db->table('catatan_pasien_uji')->delete();
    $picker->set('checkedPatients', ['00-00-08'])
        ->call('confirmPatientDeletion')
        ->call('deletePatients')
        ->assertSet('medicalRecordNumber', '');
    expect($db->table('pasien')->where('no_rkm_medis', '00-00-08')->exists())->toBeFalse();
})->with([
    'operator' => [[]],
    'doctor' => [['khanza_doctor_code' => 'D01']],
    'nurse' => [['khanza_staff_code' => 'N01', 'khanza_outpatient_access' => true]],
]);

test('verified staff can search and select patients while keeping edited registration fields', function () {
    $this->actingAs(User::factory()->create());
    addRegistrationPatient('000001', 'Dewi Lestari');
    addRegistrationPatient('000002', 'Bagas Utama');
    $connection = DB::connection('khanza');
    $connection->table('pasien')->where('no_rkm_medis', '000001')->update([
        'no_ktp' => '1234567890123456', 'nm_ibu' => 'Siti Rahma',
    ]);
    $connection->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Demo']);
    $connection->table('penjab')->insert(['kd_pj' => 'P01', 'png_jawab' => 'UMUM']);

    Livewire::test('registrasi.workspace')
        ->assertSet('registrationDate', '2026-11-25')
        ->assertSet('registrationTime', '01:15:00')
        ->assertSet('registrationClockRunning', true)
        ->assertSee('aria-label="Jalankan jam registrasi otomatis"', escape: false)
        ->assertDontSee('Kunci jam')
        ->assertSee('step="1"', escape: false)
        ->assertSee('data-modal="registration-patient-search"', escape: false)
        ->assertSee('id="registration-accordion"', escape: false)
        ->assertSee('form="registration-form"', escape: false)
        ->assertSee('aria-label="Kode Dokter"', escape: false)
        ->assertSee('aria-label="Kode Poli"', escape: false)
        ->assertSee('wire:model.live.change="doctorCode"', escape: false)
        ->assertSee('wire:model.live.change="clinicCode"', escape: false)
        ->assertDontSee('data-modal="registration-input"', escape: false)
        ->assertSee('aria-label="Cari pasien"', escape: false)
        ->set('doctorCode', 'D01')
        ->set('registrationClockRunning', false)
        ->set('registrationTime', '10:05:42')
        ->set('guarantor', 'Isian manual')
        ->call('openPatientSearch')
        ->assertDispatched('registration-focus', target: 'registration-patient-search')
        ->assertSee('Kembali ke form')
        ->assertSee('Dokter Tujuan')
        ->set('patientSearch', '%')
        ->assertSee('Pasien tidak ditemukan.')
        ->set('patientSearch', '000001')
        ->assertSee('Dewi Lestari')
        ->assertDontSee('Bagas Utama')
        ->set('patientSearch', '000123000001')
        ->assertSee('Dewi Lestari')->assertDontSee('Bagas Utama')
        ->set('patientSearch', '1234567890123456')
        ->assertSee('Dewi Lestari')->assertDontSee('Bagas Utama')
        ->set('patientSearch', 'rahma')
        ->assertSee('Dewi Lestari')->assertDontSee('Bagas Utama')
        ->set('patientSearch', 'dewi lestari')
        ->assertSee('type="button"', escape: false)
        ->assertSee('aria-label="Pilih Dewi Lestari, 000001"', escape: false)
        ->call('selectPatient', '000001')
        ->assertDispatched('registration-focus', target: 'registration-clinic')
        ->assertSet('patientSearchOpen', false)
        ->assertSet('medicalRecordNumber', '000001')
        ->assertSet('patientName', 'Dewi Lestari')
        ->assertSet('payerCode', 'P01')
        ->assertSet('cardNumber', '000123000001')
        ->assertSet('guarantor', 'Isian manual')
        ->assertSet('registrationClockRunning', false)
        ->assertSet('registrationTime', '10:05:42')
        ->call('openPatientSearch')
        ->call('selectPatient', '999999')
        ->assertDispatched('toast-show', slots: ['text' => 'Pasien tidak ditemukan. Pilih pasien lain.', 'heading' => 'Periksa data registrasi'])
        ->call('closePatientSearch')
        ->assertDispatched('registration-focus', target: 'registration-open-patient-search')
        ->assertSee('Dokter Tujuan')
        ->assertSet('medicalRecordNumber', '000001');
});

test('authorized staff can merge a duplicate patient without changing the retained identity', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    addRegistrationPatient('000001', 'Pasien Duplikat');
    addRegistrationPatient('000002', 'Pasien Utama');
    Schema::connection('khanza')->create('rekam_medis_terkait', function (Blueprint $table): void {
        $table->string('rm');
        $table->foreign('rm')->references('no_rkm_medis')->on('pasien')->cascadeOnDelete();
    });
    DB::connection('khanza')->table('rekam_medis_terkait')->insert(['rm' => '000001']);

    Livewire::test('registrasi.workspace')
        ->call('openPatientSearch')
        ->assertSee('Gabung data pasien')
        ->call('beginPatientMerge', '000001')
        ->set('patientMergeNumber', '000002')
        ->call('previewPatientMerge')
        ->assertSee('Ya, gabungkan RM')
        ->call('mergePatients')
        ->assertSet('patientSearch', '000002')
        ->assertDispatched('toast-show');

    $this->assertDatabaseMissing('pasien', ['no_rkm_medis' => '000001'], 'khanza');
    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '000002', 'nm_pasien' => 'Pasien Utama'], 'khanza');
    $this->assertDatabaseHas('rekam_medis_terkait', ['rm' => '000002'], 'khanza');
});

test('a conflicting patient reference rolls back the entire merge', function () {
    addRegistrationPatient('000001', 'Pasien Duplikat');
    addRegistrationPatient('000002', 'Pasien Utama');
    $schema = Schema::connection('khanza');
    $schema->create('catatan_pasien', fn (Blueprint $table) => $table->string('no_rkm_medis'));
    $schema->create('personal_pasien', fn (Blueprint $table) => $table->string('no_rkm_medis')->primary());
    $db = DB::connection('khanza');
    $db->table('catatan_pasien')->insert(['no_rkm_medis' => '000001']);
    $db->table('personal_pasien')->insert([['no_rkm_medis' => '000001'], ['no_rkm_medis' => '000002']]);

    expect(fn () => app(ManageRegistrationPatients::class)->merge('000001', '000002'))
        ->toThrow(QueryException::class);

    $this->assertDatabaseHas('pasien', ['no_rkm_medis' => '000001'], 'khanza');
    $this->assertDatabaseHas('catatan_pasien', ['no_rkm_medis' => '000001'], 'khanza');
    $this->assertDatabaseMissing('catatan_pasien', ['no_rkm_medis' => '000002'], 'khanza');
});

test('patient pagination resets when the search changes', function () {
    $this->actingAs(User::factory()->create());

    foreach (range(1, 51) as $index) {
        addRegistrationPatient(sprintf('%06d', $index), sprintf('Pasien %02d', $index));
    }

    Livewire::test('registrasi.workspace')
        ->call('openPatientSearch')
        ->assertSee('Pasien 50')
        ->assertDontSee('Pasien 51')
        ->call('nextPage', 'patientPage')
        ->assertSee('Pasien 51')
        ->set('patientSearch', 'Pasien 01')
        ->assertSee('Pasien 01')
        ->assertDontSee('Pasien 51');
});

test('the patient picker shows Khanza identity fields and fills the registration form', function () {
    $this->actingAs(User::factory()->create());
    addRegistrationPatient('000001', 'Dewi Lestari');
    $connection = DB::connection('khanza');
    $connection->table('pasien')->where('no_rkm_medis', '000001')->update([
        'no_ktp' => '0000000000000001',
        'alamat' => 'Jalan Simulasi Nomor 1',
        'tmp_lahir' => 'Pematangsiantar',
        'tgl_lahir' => '1991-04-20',
        'nm_ibu' => 'Ibu Simulasi',
    ]);
    $connection->table('penjab')->insert(['kd_pj' => 'P01', 'png_jawab' => 'Penjamin Uji', 'status' => '0']);

    Livewire::test('registrasi.workspace')
        ->call('openPatientSearch')
        ->assertSee('000123000001')
        ->assertSee('0000000000000001')
        ->assertSee('Jalan Simulasi Nomor 1')
        ->assertSee('Pematangsiantar')
        ->assertSee('1991-04-20')
        ->assertSee('Ibu Simulasi')
        ->call('selectPatient', '000001')
        ->assertSet('medicalRecordNumber', '000001')
        ->assertSet('patientName', 'Dewi Lestari')
        ->assertSet('guarantor', 'Keluarga Dewi Lestari')
        ->assertSet('payerCode', 'P01')
        ->assertSet('cardNumber', '000123000001')
        ->assertSet('patientNik', '0000000000000001')
        ->assertSet('patientAddress', 'Jalan Simulasi Nomor 1')
        ->assertSee('value="000001"', escape: false)
        ->assertSee('value="Dewi Lestari"', escape: false)
        ->assertSee('Penjamin Uji');
});

test('missing Khanza patient details do not show a zero card number in the form', function () {
    $this->actingAs(User::factory()->create());
    addRegistrationPatient('000001', '');
    DB::connection('khanza')->table('pasien')->where('no_rkm_medis', '000001')->update([
        'namakeluarga' => '',
        'no_peserta' => '0',
    ]);

    Livewire::test('registrasi.workspace')
        ->call('openPatientSearch')
        ->call('selectPatient', '000001')
        ->assertSet('medicalRecordNumber', '000001')
        ->assertSet('patientName', '')
        ->assertSet('guarantor', '')
        ->assertSet('cardNumber', '')
        ->assertSee('Nama pasien belum tercatat di Khanza');
});

test('suggested numbers follow the date and doctor independently of the clinic', function () {
    $this->actingAs(User::factory()->create());
    $connection = DB::connection('khanza');
    $connection->table('maping_dokter_kode')->insert([
        ['kd_dokter' => 'D01', 'kode_prefix' => 'AL'],
        ['kd_dokter' => 'D02', 'kode_prefix' => 'BR'],
    ]);

    foreach ([
        ['2026/11/25/000039', '2026-11-25', 'AL-007', 'D01', 'U01'],
        ['2026/11/25/000045', '2026-11-25', 'OLD-012', 'D01', 'U02'],
        ['2026/11/25/000046', '2026-11-25', 'BR-080', 'D02', 'U01'],
        ['2026/11/24/000008', '2026-11-24', 'AL-003', 'D01', 'U01'],
    ] as [$visit, $date, $registration, $doctor, $clinic]) {
        $connection->table('reg_periksa')->insert([
            'no_rawat' => $visit,
            'no_reg' => $registration,
            'tgl_registrasi' => $date,
            'jam_reg' => '08:00:00',
            'no_rkm_medis' => '000001',
            'kd_dokter' => $doctor,
            'kd_poli' => $clinic,
            'kd_pj' => 'P01',
            'stts' => 'Belum',
        ]);
    }

    Livewire::test('registrasi.workspace')
        ->call('openRegistration')
        ->assertSet('visitNumber', '2026/11/25/000047')
        ->assertSet('registrationNumber', '')
        ->set('clinicCode', 'U01')
        ->set('doctorCode', 'D01')
        ->assertSet('registrationNumber', 'AL-013')
        ->set('registrationNumber', 'AL-020')
        ->set('visitNumber', '2026/11/25/000100')
        ->set('clinicCode', 'U02')
        ->call('openRegistration')
        ->assertSet('registrationNumber', 'AL-020')
        ->assertSet('visitNumber', '2026/11/25/000100')
        ->set('doctorCode', 'D02')
        ->assertSet('registrationNumber', 'BR-081')
        ->assertSet('visitNumber', '2026/11/25/000100')
        ->set('doctorCode', 'D01')
        ->set('registrationDate', '2026-11-24')
        ->assertSet('visitNumber', '2026/11/24/000009')
        ->assertSet('registrationNumber', 'AL-004')
        ->set('registrationDate', '2026-11-26')
        ->assertSet('visitNumber', '2026/11/26/000001')
        ->assertSet('registrationNumber', 'AL-001')
        ->set('doctorCode', 'D03')
        ->assertSet('registrationNumber', '')
        ->assertDispatched('toast-show', dataset: ['variant' => 'danger']);

    expect($connection->table('reg_periksa')->count())->toBe(4);
});

test('verified staff can save a new outpatient visit and repeated numbers are rejected', function () {
    $this->actingAs(User::factory()->create());
    addRegistrationPatient('000001', 'Pasien Uji');
    $connection = DB::connection('khanza');
    $connection->table('pasien')->where('no_rkm_medis', '000001')->update([
        'tgl_lahir' => '1990-11-26',
        'tgl_daftar' => '2026-11-25',
        'keluarga' => 'IBU',
        'alamat' => 'Jalan Uji',
    ]);
    $connection->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Uji']);
    $connection->table('maping_dokter_kode')->insert(['kd_dokter' => 'D01', 'kode_prefix' => 'AB']);
    $connection->table('poliklinik')->insert([
        ['kd_poli' => 'U01', 'nm_poli' => 'Poli Uji', 'registrasi' => 15000, 'registrasilama' => 10000],
        ['kd_poli' => 'U02', 'nm_poli' => 'Poli Lain', 'registrasi' => 20000, 'registrasilama' => 19000],
    ]);
    $connection->table('penjab')->insert(['kd_pj' => 'P01', 'png_jawab' => 'UMUM']);

    $connection->table('penjab')->insert(['kd_pj' => '-', 'png_jawab' => '-', 'status' => '0']);
    $component = Livewire::test('registrasi.workspace')
        ->call('openRegistration')
        ->set('doctorCode', 'D01')
        ->set('clinicCode', 'U01')
        ->call('openPatientSearch')
        ->call('selectPatient', '000001')
        ->set('payerCode', '-')
        ->set('registrationTime', '10:05')
        ->call('saveRegistration')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show',
            slots: [
                'text' => 'No. Rawat 2026/11/25/000001 telah tercatat di Khanza.',
                'heading' => 'Registrasi tersimpan',
            ],
            dataset: ['variant' => 'success'],
        );

    $this->assertDatabaseHas('reg_periksa', [
        'no_rawat' => '2026/11/25/000001',
        'no_reg' => 'AB-001',
        'jam_reg' => '10:05:00',
        'no_rkm_medis' => '000001',
        'kd_pj' => '-',
        'p_jawab' => 'Keluarga Pasien Uji',
        'almt_pj' => 'Jalan Uji',
        'hubunganpj' => 'IBU',
        'biaya_reg' => 15000,
        'stts' => 'Belum',
        'stts_daftar' => 'Baru',
        'status_lanjut' => 'Ralan',
        'umurdaftar' => 35,
        'sttsumur' => 'Th',
        'status_bayar' => 'Belum Bayar',
        'status_poli' => 'Baru',
    ], 'khanza');

    $component->call('openRegistration')
        ->set('doctorCode', 'D01')
        ->set('clinicCode', 'U02')
        ->call('openPatientSearch')
        ->call('selectPatient', '000001')
        ->set('visitNumber', '2026/11/25/000001')
        ->call('saveRegistration')
        ->assertDispatched('toast-show', slots: ['text' => 'No. Rawat sudah dipakai. Masukkan nomor lain.', 'heading' => 'Periksa data registrasi'])
        ->set('visitNumber', '2026/11/25/000002')
        ->set('registrationNumber', 'AB-001')
        ->call('saveRegistration')
        ->assertDispatched('toast-show', slots: ['text' => 'No. Registrasi sudah dipakai dokter ini pada tanggal tersebut.', 'heading' => 'Periksa data registrasi']);

    $connection->table('kamar_inap')->insert(['no_rawat' => '2026/11/25/000001', 'stts_pulang' => '-']);
    $component->set('registrationNumber', 'AB-002')
        ->call('saveRegistration')
        ->assertDispatched('toast-show', slots: ['text' => 'Pasien masih dalam perawatan di kamar inap.', 'heading' => 'Periksa data registrasi'])
        ->assertDontSee('Pasien masih dalam perawatan di kamar inap.');

    $this->assertDatabaseCount('reg_periksa', 1, 'khanza');
});

test('authorized row actions load and update a visit then delete it after separate confirmation', function () {
    $operator = User::factory()->create();
    config(['simrs.registration_operator_ids' => [$operator->id]]);
    $this->actingAs($operator);
    addRegistrationPatient('000001', 'Pasien Uji');
    $connection = DB::connection('khanza');
    $connection->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Uji']);
    $connection->table('poliklinik')->insert(['kd_poli' => 'U02', 'nm_poli' => 'Poli Uji']);
    $connection->table('penjab')->insert(['kd_pj' => 'P02', 'png_jawab' => 'UMUM']);
    $connection->table('reg_periksa')->insert([
        'no_rawat' => '2026/11/25/000014',
        'no_reg' => 'AB-014',
        'tgl_registrasi' => '2026-11-25',
        'jam_reg' => '07:08:09',
        'no_rkm_medis' => '000001',
        'kd_dokter' => 'D01',
        'kd_poli' => 'U02',
        'kd_pj' => 'P02',
        'stts' => 'Belum',
        'status_lanjut' => 'Ralan',
        'status_bayar' => 'Belum Bayar',
        'p_jawab' => 'Penanggung Jawab Kunjungan',
        'status_poli' => 'Lama',
    ]);
    $connection->table('catatan_uji')->insert(['no_rawat' => '2026/11/25/000014']);

    $component = Livewire::test('registrasi.workspace')
        ->assertSee('Aksi kunjungan 2026/11/25/000014')
        ->assertSee('aria-label="Edit registrasi 2026/11/25/000014"', escape: false)
        ->call('openVisitEdit', '2026/11/25/000014')
        ->assertDispatched('registration-form-open')
        ->assertSee('Edit Registrasi')
        ->assertSet('visitNumber', '2026/11/25/000014')
        ->assertSet('registrationNumber', 'AB-014')
        ->assertSet('registrationDate', '2026-11-25')
        ->assertSet('registrationTime', '07:08:09')
        ->assertSet('registrationClockRunning', false)
        ->assertSet('doctorCode', 'D01')
        ->assertSet('clinicCode', 'U02')
        ->assertSet('medicalRecordNumber', '000001')
        ->assertSet('patientName', 'Pasien Uji')
        ->assertSet('guarantor', 'Penanggung Jawab Kunjungan')
        ->assertSet('payerCode', 'P02')
        ->assertSet('cardNumber', '000123000001')
        ->assertSet('editingVisitStatus', 'Belum')
        ->set('guarantor', 'Usulan perubahan')
        ->call('confirmVisitUpdate')
        ->assertSee('Apakah Anda yakin ingin mengubah registrasi')
        ->call('cancelVisitUpdate')
        ->assertSet('guarantor', 'Usulan perubahan')
        ->call('confirmVisitUpdate')
        ->call('updateVisit')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', dataset: ['variant' => 'info']);

    $this->assertDatabaseHas('reg_periksa', [
        'no_rawat' => '2026/11/25/000014',
        'p_jawab' => 'Usulan perubahan',
        'status_poli' => 'Lama',
    ], 'khanza');
    $this->assertDatabaseHas('catatan_uji', ['no_rawat' => '2026/11/25/000014'], 'khanza');

    $component->call('openVisitEdit', '2026/11/25/000014')
        ->set('visitNumber', '2026/11/25/000015')
        ->call('confirmVisitUpdate')
        ->call('updateVisit')
        ->assertDispatched('toast-show', slots: [
            'text' => 'Kunjungan sudah memiliki billing atau data terkait di Khanza.',
            'heading' => 'Periksa data registrasi',
        ]);
    $this->assertDatabaseMissing('reg_periksa', ['no_rawat' => '2026/11/25/000015'], 'khanza');

    $numbers = ['2026/11/25/000013', '2026/11/25/000014'];
    $row = $connection->table('reg_periksa')->where('no_rawat', $numbers[1])->first();
    $connection->table('reg_periksa')->insert(array_replace((array) $row, ['no_rawat' => $numbers[0], 'no_reg' => 'AB-013']));
    $component->set('selectedVisits', $numbers)->call('confirmVisitDeletion')
        ->assertSet('deletingVisitNumbers', $numbers)
        ->assertSee('2 registrasi')
        ->call('cancelVisitDeletion')->assertSet('selectedVisits', $numbers);
    $this->assertDatabaseCount('reg_periksa', 2, 'khanza');
    $component->call('confirmVisitDeletion')
        ->call('deleteVisit')
        ->assertDispatched('toast-show', dataset: ['variant' => 'danger']);
    $this->assertDatabaseCount('catatan_uji', 1, 'khanza');
    $this->assertDatabaseCount('reg_periksa', 2, 'khanza');

    $connection->table('catatan_uji')->delete();
    $component
        ->call('confirmVisitDeletion')
        ->assertSet('deletingVisitNumbers', $numbers)
        ->assertSee('2 registrasi')
        ->call('deleteVisit')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', dataset: ['variant' => 'danger'])
        ->call('openRegistration')
        ->assertSet('editingVisitNumber', null)
        ->assertSet('patientName', '');

    $this->assertDatabaseCount('reg_periksa', 0, 'khanza');
});

test('a verified account without registration permissions cannot edit or delete', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('registrasi.workspace')->call('openVisitEdit', '2026/11/25/000014')->assertForbidden();
    Livewire::test('registrasi.workspace')->call('confirmVisitDeletion', '2026/11/25/000014')->assertForbidden();
});

test('the visits list shows every visit for the Jakarta date in time order without pagination', function () {
    $this->actingAs(User::factory()->create());

    addRegistrationPatient('000001', 'Pasien Pertama');
    addRegistrationPatient('000002', 'Pasien Terbaru');
    $connection = DB::connection('khanza');
    $connection->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Uji']);
    $connection->table('poliklinik')->insert(['kd_poli' => 'U01', 'nm_poli' => 'Poli Uji']);
    $connection->table('penjab')->insert(['kd_pj' => 'P01', 'png_jawab' => 'Penjamin Uji']);
    $visits = [
        ['2026/11/25/000001', '2026-11-25', '08:30:00', '000001'],
        ['2026/11/25/000002', '2026-11-25', '09:15:00', '000002'],
        ['2026/11/24/000001', '2026-11-24', '14:15:00', '000001'],
    ];
    foreach (range(3, 16) as $number) {
        $visits[] = [sprintf('2026/11/25/%06d', $number), '2026-11-25', '07:00:00', '000001'];
    }

    foreach ($visits as [$number, $date, $time, $patient]) {
        $connection->table('reg_periksa')->insert([
            'no_rawat' => $number,
            'no_reg' => 'XX-001',
            'tgl_registrasi' => $date,
            'jam_reg' => $time,
            'no_rkm_medis' => $patient,
            'kd_dokter' => 'D01',
            'kd_poli' => 'U01',
            'kd_pj' => 'P01',
            'stts' => 'Belum',
        ]);
    }

    $connection->table('reg_periksa')->where('no_rawat', '2026/11/25/000002')->update(['kd_dokter' => 'D02']);
    $connection->table('reg_periksa')->where('no_rawat', '2026/11/25/000001')->update(['kd_poli' => 'U02']);
    $connection->table('dokter')->insert(['kd_dokter' => 'D99', 'nm_dokter' => 'Dokter Nonaktif', 'status' => '0']);
    $connection->table('poliklinik')->insert(['kd_poli' => 'U99', 'nm_poli' => 'Poli Nonaktif', 'status' => '0']);

    Livewire::test('registrasi.workspace')
        ->assertSee('Input Pasien')
        ->assertDontSee('Dokter Nonaktif')
        ->assertDontSee('Poli Nonaktif')
        ->assertSeeInOrder(['2026/11/25/000002', '2026/11/25/000001'])
        ->assertSee('Pasien Terbaru')
        ->assertSee('Dokter Uji')
        ->assertSee('Poli Uji')
        ->assertSee('Penjamin Uji')
        ->set('doctorCode', 'D99')
        ->set('clinicCode', 'U99')
        ->assertDontSee('Dokter Nonaktif')
        ->assertDontSee('Poli Nonaktif')
        ->assertSee('2026/11/25/000003')
        ->assertDontSee('2026/11/24/000001')
        ->set('filterStartDate', '2026-11-24')
        ->set('filterEndDate', '2026-11-24')
        ->assertSee('wire:model="filterEndDate"', escape: false)
        ->set('filterDoctorCode', 'D01')
        ->set('filterClinicCode', 'U01')
        ->call('applyVisitFilters')
        ->assertDontSee('2026/11/25/000003')
        ->assertSee('2026/11/24/000001')
        ->assertDontSee('2026/11/25/000002')
        ->assertDontSee('2026/11/25/000001')
        ->set('filterStartDate', '')
        ->call('applyVisitFilters')
        ->assertDispatched('toast-show', dataset: ['variant' => 'danger'])
        ->assertSee('2026/11/24/000001')
        ->set('filterStartDate', '2026-11-25')
        ->set('filterEndDate', '2026-11-25')
        ->call('applyVisitFilters')
        ->set('filterSearch', '000003')
        ->assertSee('2026/11/25/000003')
        ->assertDontSee('2026/11/24/000001')
        ->set('filterSearch', 'pasien terbaru')
        ->assertSee('Tidak ada kunjungan yang sesuai dengan filter')
        ->set('filterDoctorCode', '')
        ->assertSee('Tidak ada kunjungan yang sesuai dengan filter')
        ->call('applyVisitFilters')
        ->assertSee('Pasien Terbaru')
        ->set('filterSearch', '%')
        ->assertSee('Tidak ada kunjungan yang sesuai dengan filter');

    Livewire::test('registrasi.workspace')
        ->assertSet('filterStartDate', '2026-11-25')
        ->assertSet('filterEndDate', '2026-11-25')
        ->assertSet('filterSearch', '%')
        ->assertSet('filterClinicCode', 'U01');
    Livewire::test('rawat-jalan.queue')
        ->assertSet('filterSearch', '')
        ->assertSet('filterClinicCode', '');
});

test('unverified staff cannot access the registration workspace', function () {
    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('registrasi.index'))->assertRedirect(route('verification.notice'));
    Livewire::test('registrasi.workspace')->assertForbidden();
});

test('the signed in doctor is scoped automatically while a Khanza admin can choose a doctor', function () {
    config(['simrs.khanza_auth.enabled' => true]);
    $doctor = User::factory()->create([
        'name' => 'Dokter Sendiri',
        'khanza_identity' => hash('sha256', 'fixture-doctor'),
        'khanza_doctor_code' => 'D01',
    ]);
    $admin = User::factory()->create([
        'khanza_identity' => hash('sha256', 'fixture-admin'),
        'khanza_admin' => true,
    ]);
    $connection = DB::connection('khanza');
    $connection->table('dokter')->insert([
        ['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Sendiri'],
        ['kd_dokter' => 'D02', 'nm_dokter' => 'Dokter Lain'],
    ]);
    foreach (['D01' => '2026/11/25/000001', 'D02' => '2026/11/25/000002'] as $code => $number) {
        $connection->table('reg_periksa')->insert([
            'no_rawat' => $number,
            'no_reg' => 'AB-001',
            'tgl_registrasi' => '2026-11-25',
            'jam_reg' => '08:00:00',
            'no_rkm_medis' => '000001',
            'kd_dokter' => $code,
            'kd_poli' => 'U01',
            'kd_pj' => 'P01',
            'stts' => 'Belum',
        ]);
    }

    Livewire::actingAs($doctor)->test('registrasi.workspace')
        ->assertSet('filterDoctorCode', 'D01')
        ->assertSee('2026/11/25/000001')
        ->assertDontSee('2026/11/25/000002')
        ->assertDontSee('Semua dokter')
        ->set('filterDoctorCode', 'D02')
        ->call('applyVisitFilters')
        ->assertSet('filterDoctorCode', 'D01')
        ->assertDontSee('2026/11/25/000002')
        ->call('openVisitEdit', '2026/11/25/000002')->assertSet('editingVisitNumber', null)
        ->call('openVisitEdit', '2026/11/25/000001')->assertSet('editingVisitNumber', '2026/11/25/000001')
        ->assertSet('medicalRecordNumber', '000001')->assertSee('Detail Registrasi')
        ->call('confirmVisitUpdate')->assertForbidden();

    Livewire::actingAs($admin)->test('registrasi.workspace')
        ->assertSet('filterDoctorCode', '')
        ->assertSee('Semua dokter')
        ->assertSee('2026/11/25/000001')
        ->assertSee('2026/11/25/000002')
        ->set('filterDoctorCode', 'D02')
        ->call('applyVisitFilters')
        ->assertSee('2026/11/25/000002')
        ->assertDontSee('2026/11/25/000001');
});
