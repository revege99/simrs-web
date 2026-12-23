<?php

use App\Actions\CpptCatalog;
use App\Actions\PcareClient;
use App\Actions\SavePcareBridging;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2026, 11, 25)->setTime(18, 15, 42));
    $schema = Schema::connection('khanza');
    $schema->create('pasien', function (Blueprint $table): void {
        $table->string('no_rkm_medis')->primary();
        $table->string('nm_pasien');
        $table->date('tgl_lahir')->nullable();
        $table->string('no_peserta')->nullable();
        $table->string('jk')->nullable();
    });
    $schema->create('pegawai', function (Blueprint $table): void {
        $table->string('nik')->primary();
        $table->string('nama');
    });
    $schema->create('reg_periksa', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->string('no_rkm_medis');
        $table->string('kd_dokter');
        $table->string('kd_poli');
        $table->string('status_lanjut');
        $table->date('tgl_registrasi')->nullable();
        $table->string('stts');
        $table->string('status_bayar')->default('Belum Bayar');
    });
    $schema->create('poliklinik', function (Blueprint $table): void {
        $table->string('kd_poli')->primary();
        $table->string('nm_poli');
    });
    $schema->create('billing', function (Blueprint $table): void {
        $table->string('no_rawat');
    });
    $schema->create('pemeriksaan_ralan', function (Blueprint $table): void {
        $table->string('no_rawat');
        $table->date('tgl_perawatan');
        $table->time('jam_rawat');
        foreach ([
            'suhu_tubuh', 'tensi', 'berat', 'tinggi', 'respirasi', 'nadi', 'spo2', 'gcs', 'lingkar_perut',
            'keluhan', 'pemeriksaan', 'penilaian', 'rtl', 'instruksi', 'evaluasi', 'kesadaran', 'alergi', 'nip',
        ] as $field) {
            $table->string($field);
        }
        $table->primary(['no_rawat', 'tgl_perawatan', 'jam_rawat']);
    });
    $schema->create('penyakit', function (Blueprint $table): void {
        $table->string('kd_penyakit')->primary();
        $table->string('nm_penyakit');
    });
    $schema->create('master_aturan_pakai', function (Blueprint $table): void {
        $table->string('aturan')->nullable();
    });
    $schema->create('databarang', function (Blueprint $table): void {
        $table->string('kode_brng')->primary();
        $table->string('nama_brng');
        $table->string('kode_sat');
        $table->string('status');
    });
    $schema->create('set_depo_ralan', function (Blueprint $table): void {
        $table->string('kd_poli');
        $table->string('kd_bangsal');
    });
    $schema->create('set_lokasi', function (Blueprint $table): void {
        $table->string('kd_bangsal');
    });
    $schema->create('gudangbarang', function (Blueprint $table): void {
        $table->string('kode_brng');
        $table->string('kd_bangsal');
        $table->string('no_batch')->default('');
        $table->string('no_faktur')->default('');
        $table->decimal('stok');
    });
    $schema->create('resep_obat', function (Blueprint $table): void {
        $table->string('no_resep')->primary();
        foreach (['no_rawat', 'kd_dokter', 'status'] as $field) {
            $table->string($field)->nullable();
        }
        foreach (['tgl_perawatan', 'tgl_peresepan', 'tgl_penyerahan'] as $field) {
            $table->date($field)->nullable();
        }
        foreach (['jam', 'jam_peresepan', 'jam_penyerahan'] as $field) {
            $table->time($field)->nullable();
        }
    });
    $schema->create('resep_dokter', function (Blueprint $table): void {
        $table->string('no_resep');
        $table->string('kode_brng');
        $table->decimal('jml');
        $table->string('aturan_pakai');
    });
    $schema->create('diagnosa_pasien', function (Blueprint $table): void {
        $table->string('no_rawat');
        $table->string('kd_penyakit');
        $table->string('status');
        $table->unsignedTinyInteger('prioritas');
        $table->string('status_penyakit');
        $table->string('nonSpesialis')->nullable()->default('true');
        $table->primary(['no_rawat', 'kd_penyakit', 'status']);
    });
});

afterEach(function () {
    DB::purge('khanza');
});

function cpptVisit(string $doctor = 'D01'): string
{
    $db = DB::connection('khanza');
    $db->table('pasien')->insert(['no_rkm_medis' => '000001', 'nm_pasien' => 'Pasien CPPT Uji']);
    $db->table('reg_periksa')->insert([
        'no_rawat' => '2026/11/26/000001',
        'no_rkm_medis' => '000001',
        'kd_dokter' => $doctor,
        'kd_poli' => 'U01',
        'status_lanjut' => 'Ralan',
        'stts' => 'Belum',
    ]);

    return '2026/11/26/000001';
}

test('CPPT visit history loads the selected patient visit and prevents access to another patient', function (): void {
    $current = cpptVisit();
    $previous = '2026/11/20/000001';
    $unrelated = '2026/11/20/000002';
    $db = DB::connection('khanza');
    $schema = $db->getSchemaBuilder();
    $db->table('reg_periksa')->insert([
        ['no_rawat' => $previous, 'no_rkm_medis' => '000001', 'kd_dokter' => 'D01', 'kd_poli' => 'U01', 'status_lanjut' => 'Ralan', 'stts' => 'Sudah', 'tgl_registrasi' => '2026-11-20'],
        ['no_rawat' => $unrelated, 'no_rkm_medis' => '000002', 'kd_dokter' => 'D01', 'kd_poli' => 'U01', 'status_lanjut' => 'Ralan', 'stts' => 'Sudah', 'tgl_registrasi' => '2026-11-20'],
    ]);
    $db->table('pemeriksaan_ralan')->insert([
        'no_rawat' => $previous, 'tgl_perawatan' => '2026-11-20', 'jam_rawat' => '08:00:00', 'nip' => 'N01',
        'keluhan' => 'Keluhan kunjungan sebelumnya',
    ] + array_fill_keys($schema->getColumnListing('pemeriksaan_ralan'), ''));
    foreach (['rawat_jl_dr', 'rawat_jl_pr', 'rawat_jl_drpr'] as $table) {
        $schema->create($table, function (Blueprint $table): void {
            foreach (['no_rawat', 'tgl_perawatan', 'jam_rawat', 'kd_jenis_prw'] as $field) {
                $table->string($field);
            }
        });
    }
    $schema->create('jns_perawatan', function (Blueprint $table): void {
        $table->string('kd_jenis_prw')->primary();
        $table->string('nm_perawatan');
    });
    $db->table('jns_perawatan')->insert(['kd_jenis_prw' => 'P01', 'nm_perawatan' => 'Tindakan uji']);
    $db->table('rawat_jl_dr')->insert(['no_rawat' => $previous, 'tgl_perawatan' => '2026-11-20', 'jam_rawat' => '08:01:00', 'kd_jenis_prw' => 'P01']);
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01']));

    for ($day = 10; $day <= 14; $day++) {
        $db->table('reg_periksa')->insert([
            'no_rawat' => "2026/11/{$day}/000001", 'no_rkm_medis' => '000001', 'kd_dokter' => 'D01',
            'kd_poli' => 'U01', 'status_lanjut' => 'Ralan', 'stts' => 'Sudah', 'tgl_registrasi' => "2026-11-{$day}",
        ]);
    }

    $page = Livewire::test('rawat-jalan.cppt', ['section' => 'pemeriksaan', 'visitNumber' => $current])
        ->assertDontSee($previous)
        ->call('openPatientHistory')->assertSee($previous)->assertDontSee($unrelated)
        ->assertSee('Total Kunjungan')->assertSee('7 kali')->assertSee('20 Nov 2026')
        ->assertDontSee('Buka SOAP');
    $db->enableQueryLog();
    try {
        $db->flushQueryLog();
        $page->call('showPatientHistoryTab', 'soap')->assertSee($previous)
            ->assertDontSee('2026/11/10/000001')->assertDontSee('Keluhan kunjungan sebelumnya');
        expect(collect($db->getQueryLog())->contains(fn (array $query): bool => str_contains($query['query'], 'pemeriksaan_ralan')
            && in_array($previous, $query['bindings'], true)))->toBeFalse();
    } finally {
        $db->disableQueryLog();
    }

    $page->set('soapVisitLimit', 10)->assertDontSee('2026/11/10/000001')
        ->call('applySoapVisitLimit')->assertSee('2026/11/10/000001')
        ->call('toggleSoapVisit', $previous)->assertSee('Keluhan kunjungan sebelumnya')
        ->call('toggleSoapVisit', $previous)->assertDontSee('Keluhan kunjungan sebelumnya')
        ->call('showPatientHistoryTab', 'perawatan')->assertSee('Tindakan uji')
        ->call('showPatientHistoryTab', 'soap')
        ->call('toggleSoapVisit', $unrelated)->assertStatus(404);
});

test('a nurse opens the CPPT route and saves an examination under their Khanza staff code', function () {
    $visit = cpptVisit();
    $nurse = User::factory()->create([
        'name' => 'Perawat Uji',
        'khanza_staff_code' => 'N01',
        'khanza_outpatient_access' => true,
    ]);
    DB::connection('khanza')->table('pegawai')->insert(['nik' => 'N01', 'nama' => 'Perawat Uji']);
    $response = $this->actingAs($nurse)
        ->get(route('rawat-jalan.cppt', ['section' => 'pemeriksaan', 'visit' => $visit]))
        ->assertOk()
        ->assertSee('Pasien CPPT Uji')
        ->assertSee('form="cppt-examination-form"', escape: false)
        ->assertDontSee('Simpan Pemeriksaan')
        ->assertSee('Input Resep')
        ->assertSee('Tensi (mmHg)')
        ->assertSee('aria-label="Data pemeriksaan"', escape: false)
        ->assertSee('x-on:click="openDictation($event)"', escape: false)
        ->assertDontSee('showTab(', escape: false);

    expect(preg_match('/<script\b(?=[^>]*\bdata-csrf=)(?=[^>]*\bdefer="[^"]*")[^>]*>/s', $response->getContent()))->toBe(1);

    $component = Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'pemeriksaan'])
        ->assertSet('examTime', '01:15:42')
        ->assertSet('consciousness', 'Compos Mentis')
        ->set('clockRunning', false)
        ->set('examTime', '08:05:23')
        ->set('notes.keluhan', 'Catatan pemeriksaan uji')
        ->set('notes.pemeriksaan', "Baris pertama\nBaris kedua")
        ->set('vitals.tensi', '120/80')
        ->set('consciousness', 'Somnolence')
        ->call('saveExamination')
        ->assertHasNoErrors()
        ->assertSet('consciousness', 'Compos Mentis')
        ->assertSee('Catatan pemeriksaan uji')
        ->assertSee('120/80')
        ->assertDispatched('toast-show', dataset: ['variant' => 'success'])
        ->set('notes.keluhan', 'Percobaan kedua')
        ->set('consciousness', 'Compos Mentis')
        ->call('saveExamination')
        ->assertHasErrors('examination');

    $this->assertDatabaseCount('pemeriksaan_ralan', 1, 'khanza');
    $this->assertDatabaseHas('pemeriksaan_ralan', [
        'no_rawat' => $visit,
        'nip' => 'N01',
        'tgl_perawatan' => '2026-11-26',
        'jam_rawat' => '08:05:23',
        'keluhan' => 'Catatan pemeriksaan uji',
        'pemeriksaan' => "Baris pertama\nBaris kedua",
        'tensi' => '120/80',
    ], 'khanza');

    $component->assertSee('Pilih pemeriksaan 2026-11-26 08:05:23')
        ->assertSee("editExamination('2026-11-26', '08:05:23')")
        ->call('editExamination', '2026-11-26', '08:05:23')
        ->assertDispatched('cppt-examination-picked')
        ->assertDontSee('Batal edit')
        ->assertSet('clockRunning', false)
        ->assertSet('notes.keluhan', 'Catatan pemeriksaan uji')
        ->assertSet('vitals.tensi', '120/80')
        ->assertSet('consciousness', 'Somnolence')
        ->set('notes.keluhan', 'Catatan telah diedit')
        ->set('examTime', '08:05:24')
        ->call('updateExamination')
        ->assertHasNoErrors()
        ->assertSet('editingExamination', null)
        ->assertSee('Catatan telah diedit');

    $this->assertDatabaseCount('pemeriksaan_ralan', 1, 'khanza');
    $this->assertDatabaseHas('pemeriksaan_ralan', ['no_rawat' => $visit, 'jam_rawat' => '08:05:24', 'keluhan' => 'Catatan telah diedit'], 'khanza');

    $component->set('examTime', '08:05:25')
        ->set('notes.keluhan', str_repeat('Catatan panjang ', 12).'Akhir catatan')
        ->set('consciousness', 'Compos Mentis')
        ->call('saveExamination')
        ->assertHasNoErrors()
        ->assertDontSee('Akhir catatan')
        ->set('selectedRecords', ['2026-11-26|08:05:24', '2026-11-26|08:05:25'])
        ->call('confirmDeletion')
        ->assertSee('2 catatan CPPT');

    $this->assertDatabaseCount('pemeriksaan_ralan', 2, 'khanza');

    $component
        ->call('deleteSelected')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('pemeriksaan_ralan', 0, 'khanza');
});

test('opening an examination from the outpatient queue warns only when the call is unrecorded', function (): void {
    $visit = cpptVisit();
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01']));
    $params = ['section' => 'pemeriksaan', 'visit' => $visit];
    $fromQueue = route('rawat-jalan.cppt', $params + ['check_queue_call' => 1]);

    $this->get($fromQueue)->assertOk()->assertDontSee('Pasien belum dipanggil');

    Schema::connection('khanza')->create('antrean_fktp_attendances', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
    });

    $this->get($fromQueue)->assertOk()->assertSee('Pasien belum dipanggil');
    $this->get(route('rawat-jalan.cppt', $params))->assertOk()->assertDontSee('Pasien belum dipanggil');

    Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'pemeriksaan', 'checkQueueCall' => true])
        ->assertSet('uncalledPatientNoticeOpen', true)
        ->set('uncalledPatientNoticeOpen', false)->call('$refresh')
        ->assertDontSee('Pasien belum dipanggil');

    DB::connection('khanza')->table('antrean_fktp_attendances')->insert(['no_rawat' => $visit]);
    $this->get($fromQueue)->assertOk()->assertDontSee('Pasien belum dipanggil');
});

test('CPPT bridging shows dated patient history and loads the form and selected details on demand', function () {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 24));
    $visit = cpptVisit();
    $db = DB::connection('khanza');
    foreach (['antrean_terkirim_bpjs', 'antrean_fktp_attendances', 'pcare_pendaftaran'] as $table) {
        Schema::connection('khanza')->create($table, function (Blueprint $definition) use ($table): void {
            $definition->string('no_rawat')->primary();
            if ($table === 'pcare_pendaftaran') {
                $definition->string('kdTkp')->nullable();
            }
        });
    }
    $db->table('antrean_terkirim_bpjs')->insert(['no_rawat' => $visit]);
    $db->table('antrean_fktp_attendances')->insert(['no_rawat' => '2026/11/26/000099']);
    $db->table('pasien')->where('no_rkm_medis', '000001')->update([
        'no_peserta' => '0000000000001', 'tgl_lahir' => '1981-08-01', 'jk' => 'P',
    ]);
    $db->table('reg_periksa')->where('no_rawat', $visit)->update(['tgl_registrasi' => '2026-11-26']);
    $db->table('poliklinik')->insert(['kd_poli' => 'U01', 'nm_poli' => 'Poli Uji']);
    Schema::connection('khanza')->create('maping_poliklinik_pcare', function (Blueprint $table): void {
        $table->string('kd_poli_rs');
        $table->string('kd_poli_pcare');
        $table->string('nm_poli_pcare');
    });
    Schema::connection('khanza')->create('maping_dokter_pcare', function (Blueprint $table): void {
        $table->string('kd_dokter');
        $table->string('kd_dokter_pcare');
        $table->string('nm_dokter_pcare');
    });
    $db->table('maping_poliklinik_pcare')->insert(['kd_poli_rs' => 'U01', 'kd_poli_pcare' => '001', 'nm_poli_pcare' => 'Poli PCare Uji']);
    $db->table('maping_dokter_pcare')->insert(['kd_dokter' => 'D01', 'kd_dokter_pcare' => '7788', 'nm_dokter_pcare' => 'Dokter PCare Uji']);
    $exam = array_fill_keys(['suhu_tubuh', 'tensi', 'berat', 'tinggi', 'respirasi', 'nadi', 'spo2', 'gcs', 'lingkar_perut',
        'pemeriksaan', 'penilaian', 'rtl', 'instruksi', 'evaluasi', 'kesadaran', 'alergi', 'nip'], '');
    foreach (['07:00:00' => 'Keluhan lama dari pemeriksaan', '08:00:00' => str_repeat('Keluhan pemeriksaan terbaru ', 5).'Akhir cuplikan'] as $time => $complaint) {
        $db->table('pemeriksaan_ralan')->insert($exam + ['no_rawat' => $visit, 'tgl_perawatan' => '2026-11-26', 'jam_rawat' => $time, 'keluhan' => $complaint]);
    }
    $db->table('pemeriksaan_ralan')->where('no_rawat', $visit)->where('jam_rawat', '08:00:00')->update([
        'nip' => 'D01', 'tensi' => '120 / 80 mmHg', 'tinggi' => '167', 'suhu_tubuh' => '36,5',
        'kesadaran' => 'Somnolence', 'pemeriksaan' => 'Objek Pemeriksaan Uji', 'rtl' => 'Plan Pemeriksaan Uji',
        'instruksi' => 'Instruksi terapi non obat terbaru',
    ]);
    foreach (['D4' => 4, 'D1' => 2, 'D2' => 1, 'D3' => 3] as $code => $priority) {
        $db->table('penyakit')->insert(['kd_penyakit' => $code, 'nm_penyakit' => 'Diagnosis prioritas '.$priority]);
        $db->table('diagnosa_pasien')->insert([
            'no_rawat' => $visit, 'kd_penyakit' => $code, 'prioritas' => $priority, 'status' => 'Ralan',
            'status_penyakit' => 'Baru', 'nonSpesialis' => [1 => 'false', 2 => 'true', 3 => null, 4 => 'true'][$priority],
        ]);
    }
    foreach ([
        'pcare_kunjungan_umum' => ['2026-11-21', 'RIWAYAT-UMUM'],
        'pcare_rujuk_subspesialis' => ['2026-11-24', 'RIWAYAT-SPESIALIS'],
        'pcare_rujuk_khusus' => ['2026-11-23', 'RIWAYAT-KHUSUS'],
    ] as $table => [$date, $number]) {
        Schema::connection('khanza')->create($table, function (Blueprint $table): void {
            foreach (['no_rawat', 'noKunjungan', 'tglDaftar', 'no_rkm_medis', 'nmPoli', 'keluhan'] as $column) {
                $table->string($column);
            }
            $table->string('noKartu')->nullable();
            $table->string('anamnesa')->nullable();
        });
        $db->table($table)->insert(['no_rawat' => $visit, 'no_rkm_medis' => '000001', 'tglDaftar' => $date,
            'noKunjungan' => $number, 'nmPoli' => 'Poli Riwayat', 'keluhan' => 'Keluhan '.$number,
            'noKartu' => '0000000114759', 'anamnesa' => 'Anamnesa '.$number]);
    }
    $otherVisit = '2026/11/26/000099';
    $db->table('pcare_rujuk_khusus')->insert(['no_rawat' => $otherVisit, 'no_rkm_medis' => '000002', 'tglDaftar' => '2026-11-24',
        'noKunjungan' => 'PASIEN-LAIN', 'nmPoli' => 'Poli Lain', 'keluhan' => 'Keluhan pasien lain']);
    $secondReferral = '2026/11/26/000002';
    $db->table('pcare_rujuk_subspesialis')->insert([
        'no_rawat' => $secondReferral, 'no_rkm_medis' => '000001', 'tglDaftar' => '2026-11-24',
        'noKunjungan' => 'RUJUKAN-KEDUA', 'nmPoli' => 'Poli Riwayat', 'keluhan' => 'Keluhan kedua',
    ]);
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01', 'khanza_staff_code' => 'D01']));

    $db->enableQueryLog();
    try {
        $this->get(route('rawat-jalan.cppt', ['section' => 'pemeriksaan', 'visit' => $visit]))->assertOk()
            ->assertSeeInOrder(['Ambil antrean: Sudah tercatat', 'Panggil: Belum tercatat'])
            ->assertDontSee('Pendaftaran: Belum tercatat')->assertDontSee('Pelayanan: Sudah tercatat');
        expect(implode(' ', array_column($db->getQueryLog(), 'query')))->not->toContain('pcare_');
    } finally {
        $db->disableQueryLog();
        $db->flushQueryLog();
    }

    $this->get(route('rawat-jalan.cppt', ['section' => 'bridging', 'visit' => $visit]))
        ->assertOk()
        ->assertSeeInOrder(['Ambil antrean: Sudah tercatat', 'Panggil: Belum tercatat', 'Pendaftaran: Belum tercatat', 'Pelayanan: Sudah tercatat'])
        ->assertSee('RIWAYAT-SPESIALIS')
        ->assertSee('RIWAYAT-KHUSUS')
        ->assertSee('RIWAYAT-UMUM')
        ->assertSee('cppt-medical-record', escape: false)
        ->assertDontSee('id="cppt-date"', escape: false)
        ->assertDontSee('aria-label="Jam pemeriksaan"', escape: false)
        ->assertDontSee('cppt-visit-number', escape: false)
        ->assertDontSee('PASIEN-LAIN')
        ->assertSee('Keluhan RIWAYAT-SPESIALIS')
        ->assertDontSee('Pemeriksaan Fisik')
        ->assertSee('disable-click-outside', escape: false)
        ->assertSee('disable-escape', escape: false)
        ->assertDontSee('showTab(', escape: false);

    $pcare = $this->mock(PcareClient::class);
    $pcare->shouldReceive('specialistReferences')->once()
        ->andReturn([['code' => 'ANA', 'name' => 'Anak']]);
    $pcare->shouldReceive('subspecialistReferences')->once()->with('ANA')
        ->andReturn([['code' => '027', 'name' => 'Anak Alergi Imunologi']]);
    $pcare->shouldReceive('facilityReferences')->once()
        ->andReturn([['code' => '9', 'name' => 'AMBULAN'], ['code' => '8', 'name' => 'Sarana Uji']]);
    $pcare->shouldReceive('dischargeStatusReferences')->once()->with(false)
        ->andReturn([['code' => '3', 'name' => 'Berobat Jalan']]);
    $pcare->shouldReceive('diagnosisReferences')->times(3)->with('r50')
        ->andReturn([
            ['code' => 'R50', 'name' => 'Demam Uji', 'nonSpesialis' => false],
            ['code' => 'R50.9', 'name' => 'Demam Lain', 'nonSpesialis' => true],
        ]);
    $pcare->shouldReceive('diagnosisReferences')->once()->with('R50.9')
        ->andReturn([['code' => 'R50.9', 'name' => 'Demam Lain', 'nonSpesialis' => true]]);
    $pcare->shouldReceive('dischargeStatusReferences')->once()->with(true)
        ->andReturn([['code' => '1', 'name' => 'Pulang Membaik']]);
    $pcare->shouldReceive('specialReferralProviderReferences')->once()->with('IGD', '0000000000001', '29-11-2026')
        ->andReturn([['code' => '0114R050', 'name' => 'PPK Khusus Uji', 'class' => 'B', 'branch' => 'Cabang Uji', 'schedule' => 'Selasa 08:00']]);
    $pcare->shouldReceive('bloodDisorderReferralProviderReferences')->once()->with('THA', '8', '0000000000001', '29-11-2026')
        ->andReturn([['code' => '0114R051', 'name' => 'PPK Thalasemia Uji', 'class' => 'D', 'branch' => 'Cabang Uji', 'schedule' => 'Rabu 08:00']]);
    $pcare->shouldReceive('referralProviderReferences')->once()->with('027', '9', '28-11-2026')
        ->andReturn([['code' => '0114R049', 'name' => 'PPK Uji', 'class' => 'D', 'branch' => 'Cabang Uji', 'schedule' => 'Senin 08:00–12:00']]);
    $pcare->shouldReceive('bridgingParticipant')->with('0000000000001')->twice()
        ->andReturn(['card' => '0000000000001', 'type' => 'PEKERJA MANDIRI', 'gender' => 'Perempuan', 'status' => 'AKTIF', 'provider' => '0114A026'], null);
    $db->table('pcare_pendaftaran')->insert([
        ['no_rawat' => $visit, 'kdTkp' => '20 Rawat Inap'],
        ['no_rawat' => $secondReferral, 'kdTkp' => '50 Promotif Preventif'],
    ]);
    $page = Livewire::test('rawat-jalan.cppt', ['section' => 'bridging', 'visitNumber' => $visit])
        ->assertSee('Cetak rujukan RIWAYAT-SPESIALIS')->assertSee('Cetak rujukan RUJUKAN-KEDUA')
        ->assertSee('20 Rawat Inap')->assertSee('50 Promotif Preventif')
        ->assertSee(route('rawat-jalan.cppt.referral', ['visit' => $visit]))
        ->assertSee(route('rawat-jalan.cppt.referral', ['visit' => $secondReferral]))
        ->assertSet('bridgingStartDate', '2025-11-24')
        ->assertSet('bridgingEndDate', '2026-11-24')
        ->assertSeeInOrder(['RIWAYAT-SPESIALIS', 'RIWAYAT-KHUSUS', 'RIWAYAT-UMUM'])
        ->call('openBridgingEdit', 'kunjungan', $visit)
        ->assertSet('editingBridgingVisit.number', 'RIWAYAT-UMUM')
        ->assertSet('bridgingParticipant.card', '0000000114759')
        ->assertSee('value="20" selected', escape: false)
        ->assertSee('Edit Kunjungan PCare')
        ->assertSee('Anamnesa RIWAYAT-UMUM')
        ->assertDontSee('window.confirm(', escape: false)
        ->call('preparePcareBridgingEdit', ['suhu' => '36,5'], '-1', '')
        ->assertSee('Konfirmasi perubahan')->assertSee('Ya, ganti')
        ->assertSet('pendingBridgingEdit.input.suhu', '36,5')
        ->call('cancelPcareBridgingEdit')->assertSet('pendingBridgingEdit', null)
        ->assertDontSee('Ya, ganti')->assertSet('bridgingFormOpen', true)
        ->call('preparePcareBridgingEdit', [], '-1', '')
        ->call('confirmPcareBridgingEdit')->assertDispatched('toast-show')
        ->assertSet('pendingBridgingEdit', null)->assertSet('bridgingFormOpen', true)
        ->call('preparePcareBridgingEdit', ['kode-diagnosa-1' => 'R50.9'], '-1', '', 'subspesialis')
        ->assertSet('pendingBridgingEdit.referral', 'subspesialis')->assertSee('menjadi rujukan?')
        ->call('confirmPcareBridgingEdit')->assertDispatched('toast-show', slots: [
            'text' => 'Diagnosa pasien membutuhkan TACC.', 'heading' => 'Bridging belum tersimpan',
        ])->assertSet('bridgingFormOpen', true)
        ->call('preparePcareBridgingEdit', ['kode-diagnosa-3' => 'D1'], '-1', '', 'subspesialis')
        ->call('confirmPcareBridgingEdit')->assertDispatched('toast-show', slots: [
            'text' => 'Diagnosa pasien membutuhkan TACC.', 'heading' => 'Bridging belum tersimpan',
        ])->assertSet('bridgingFormOpen', true)
        ->call('closeBridgingForm')->assertSet('editingBridgingVisit', null)
        ->assertSee('Keluhan RIWAYAT-SPESIALIS')
        ->assertSee('90 hari tersisa')->assertSee('22/02/2027')
        ->assertDontSee('Keluhan pasien lain')
        ->call('openBridgingForm')
        ->assertSee('value="0114A026"', escape: false)
        ->assertSee('form="cppt-bridging-save"', escape: false)
        ->call('savePcareBridging', [], false, null, '', '')->assertDispatched('toast-show')->assertSet('bridgingFormOpen', true)
        ->assertSeeInOrder(['Pendaftaran', 'Pemeriksaan Fisik', 'Tgl. Kunj', 'Tgl Pulang', 'Rujuk Lanjut'])
        ->assertSee('0000000000001')
        ->assertSee('Poli PCare Uji')->assertSee('value="001"', escape: false)
        ->assertSee('Dokter PCare Uji')->assertSee('value="7788"', escape: false)
        ->assertSee('value="120"', escape: false)->assertSee('value="80"', escape: false)
        ->assertSee('value="167"', escape: false)->assertSee('value="36,5"', escape: false)
        ->assertSee('Somnolence')->assertSee('Objek Pemeriksaan Uji')->assertSee('Plan Pemeriksaan Uji')
        ->assertSee('value="Instruksi terapi non obat terbaru"', escape: false)
        ->assertSee('Berobat Jalan')->assertSee('Sanam (Sembuh)')
        ->assertSeeInOrder(['Diagnosis prioritas 1', 'Diagnosis prioritas 2', 'Diagnosis prioritas 3'])
        ->assertDontSee('Diagnosis prioritas 4')
        ->assertSee('PEKERJA MANDIRI')->assertSee('Perempuan')->assertSee('value="AKTIF"', escape: false)
        ->assertSet('bridgingParticipant.card', '0000000000001')
        ->assertSee('Keluhan pemeriksaan terbaru')->assertDontSee('Akhir cuplikan')->assertDontSee('Keluhan lama dari pemeriksaan')
        ->assertSee('value="false"', escape: false)->assertSee('value="50"', escape: false)
        ->assertSet('referralSpecialists', [])
        ->call('loadReferralSpecialists')->assertSee('ANA')
        ->call('chooseReferralSpecialist', 0)->assertSee('Anak Alergi Imunologi')
        ->call('chooseReferralSubspecialist', 0)
        ->assertSet('referralSubspecialist', ['code' => '027', 'name' => 'Anak Alergi Imunologi'])
        ->assertSee('value="027"', escape: false)->assertSet('bridgingFormOpen', true)
        ->assertSet('referralFacilities', null)
        ->assertSet('referralFacility', ['code' => '9', 'name' => 'AMBULAN'])
        ->call('openDiagnosisPicker', 'Diagnosa 1')->assertSet('diagnosisReferences', null)
        ->set('diagnosisSearch', 'r50')->assertSeeInOrder(['Nonspesialis', 'Demam Uji', 'false'])->call('chooseDiagnosisReference', 0)
        ->assertDispatched('cppt-diagnosis-selected', slot: 'Diagnosa 1', diagnosis: ['code' => 'R50', 'name' => 'Demam Uji', 'nonSpesialis' => false])
        ->call('openDiagnosisPicker', 'Diagnosa 2')->set('diagnosisSearch', 'r50')->call('chooseDiagnosisReference', 1)
        ->assertDispatched('cppt-diagnosis-selected', slot: 'Diagnosa 2', diagnosis: ['code' => 'R50.9', 'name' => 'Demam Lain', 'nonSpesialis' => true])
        ->call('openDiagnosisPicker', 'Diagnosa 3')->set('diagnosisSearch', 'r50')->call('chooseDiagnosisReference', 0)
        ->assertDispatched('cppt-diagnosis-selected', slot: 'Diagnosa 3', diagnosis: ['code' => 'R50', 'name' => 'Demam Uji', 'nonSpesialis' => false])
        ->call('openDischargeStatuses', '10')->assertSet('dischargeStatuses.0.code', '3')
        ->call('openDischargeStatuses', '20')->assertSee('Pulang Membaik')
        ->call('chooseDischargeStatus', 0)->assertDispatched('cppt-discharge-status-selected', status: ['code' => '1', 'name' => 'Pulang Membaik'])
        ->call('loadReferralProviders')->assertHasErrors('referralProvider')
        ->call('loadReferralFacilities')->assertSee('Sarana Uji')
        ->call('chooseReferralFacility', 1)->assertSet('referralFacility.code', '8')
        ->call('chooseReferralFacility', 0)->assertSet('referralFacility.code', '9')
        ->set('referralDate', '')->call('loadReferralProviders')->assertHasErrors('referralDate')
        ->set('referralDate', '2026-11-28')->call('loadReferralProviders')->assertHasNoErrors()->assertSee('PPK Uji')
        ->assertSee('Cabang Uji')->assertSee('Senin 08:00–12:00')
        ->call('chooseReferralProvider', 0)->assertSet('referralProvider.code', '0114R049')
        ->assertSet('referralProvider.schedule', 'Senin 08:00–12:00')->assertSee('value="Senin 08:00–12:00"', escape: false)
        ->set('referralDate', '2026-11-29')->assertSet('referralProvider', null)->assertSet('referralProviders', null)
        ->assertSee('ALIH RAWAT IGD')->assertSee('HIV-ODHA HIV')
        ->assertDontSee('Ambil referensi khusus')
        ->call('loadSpecialReferralProviders')->assertHasErrors('specialReferralProvider')
        ->set('specialReferralCode', 'IGD')->call('loadSpecialReferralProviders')->assertHasNoErrors()->assertSee('PPK Khusus Uji')
        ->call('chooseSpecialReferralProvider', 0)->assertSet('specialReferralCode', 'IGD')
        ->assertSet('specialReferralProvider', ['code' => '0114R050', 'name' => 'PPK Khusus Uji'])
        ->assertSee('Rujukan Khusus Layanan Prioritas')->assertSee('Rujukan Khusus Thalasemia dan Hemofilia')
        ->assertSee('THALASEMIA THA')->assertSee('HEMOFILI HEM')->assertSee('ANAK HEMATOLOGI ONKOLOGI 30')
        ->set('bloodDisorderCode', 'THA')->call('loadSpecialReferralProviders', true)->assertHasErrors('bloodDisorderProvider')
        ->set('bloodDisorderSubspecialist', '8')->call('loadSpecialReferralProviders', true)->assertHasNoErrors()->assertSee('PPK Thalasemia Uji')
        ->call('chooseSpecialReferralProvider', 0, true)
        ->assertSet('bloodDisorderProvider', ['code' => '0114R051', 'name' => 'PPK Thalasemia Uji'])
        ->assertSet('specialReferralProvider.code', '0114R050')
        ->set('bloodDisorderSubspecialist', '30')->assertSet('bloodDisorderProvider', null)
        ->set('specialReferralCode', 'HIV')->assertSet('specialReferralProvider', null);

    $prefilledDiagnoses = $page->instance()->bridgingPrefill()['visitFields'];
    expect($prefilledDiagnoses['Diagnosa 1'])->toBe(['D2', 'Diagnosis prioritas 1', false])
        ->and($prefilledDiagnoses['Diagnosa 2'])->toBe(['D1', 'Diagnosis prioritas 2', true])
        ->and($prefilledDiagnoses['Diagnosa 3'])->toBe(['D3', 'Diagnosis prioritas 3', null]);

    $html = html_entity_decode($page->html(), ENT_QUOTES | ENT_HTML5);
    foreach (['Diagnosa 1', 'Diagnosa 2', 'Diagnosa 3'] as $label) {
        expect($html)->toContain('x-model="diagnoses[\''.$label.'\'][0]"', 'x-model="diagnoses[\''.$label.'\'][1]"');
        expect($html)->toContain('x-bind:value="String(diagnoses[\''.$label.'\'][2] ?? \'\')"');
    }

    $writer = $this->mock(SavePcareBridging::class);
    $writer->shouldNotReceive('submit');
    $subspecialtyInput = ['tglDaftar' => '2026-11-26', 'kode-diagnosa-2' => 'R50.9'];
    $page->call('savePcareBridging', ['kode-diagnosa-1' => 'D2', 'kode-diagnosa-3' => 'D1'], true, 'subspesialis', '', '')
        ->assertDispatched('toast-show', slots: ['text' => 'Diagnosa pasien membutuhkan TACC.', 'heading' => 'Bridging belum tersimpan'])
        ->assertSet('bridgingFormOpen', true);
    foreach (['', '-1'] as $missingTacc) {
        $page->call('savePcareBridging', $subspecialtyInput, true, 'subspesialis', $missingTacc, '')
            ->assertDispatched('toast-show', slots: ['text' => 'Diagnosa pasien membutuhkan TACC.', 'heading' => 'Bridging belum tersimpan'])
            ->assertSet('bridgingFormOpen', true);
    }

    $writer = $this->mock(SavePcareBridging::class);
    $writer->shouldReceive('submit')->once()->andThrow(ValidationException::withMessages(['pcareResponse' => 'suhu tidak valid']));
    $page->call('savePcareBridging', $subspecialtyInput, true, 'subspesialis', '1', '< 3 Hari')
        ->assertHasNoErrors()->assertDispatched('toast-show', slots: [
            'text' => 'suhu tidak valid', 'heading' => 'Bridging belum tersimpan',
        ])->assertSet('bridgingFormOpen', true);

    $writer->shouldReceive('submit')->once()->andReturn('Pendaftaran PCare tersimpan.');
    $page->call('savePcareBridging', ['tglDaftar' => '2026-11-26'], false, null, '', '')
        ->assertHasNoErrors()->assertDispatched('toast-show', slots: ['text' => 'Pendaftaran PCare tersimpan.'])
        ->assertSet('bridgingFormOpen', false)->assertDontSee('Pemeriksaan Fisik')->assertSet('referralSubspecialist', null)
        ->call('openBridgingForm')->assertSet('bridgingParticipant', null)
        ->assertSet('bridgingFormOpen', false)
        ->assertDispatched('toast-show', slots: ['text' => 'Data peserta yang cocok tidak ditemukan di PCare.', 'heading' => 'Data Bridging belum dapat dibuka'])
        ->assertDontSee('Data peserta yang cocok tidak ditemukan di PCare.')
        ->assertDontSee('PEKERJA MANDIRI')
        ->call('closeBridgingForm')
        ->set('bridgingStartDate', '2026-11-23')->set('bridgingEndDate', '2026-11-23')
        ->call('filterBridgingHistory')->assertHasNoErrors()
        ->assertSee('RIWAYAT-KHUSUS')->assertDontSee('RIWAYAT-SPESIALIS')->assertDontSee('RIWAYAT-UMUM')
        ->set('bridgingEndDate', '2026-11-22')
        ->call('filterBridgingHistory')->assertHasErrors(['bridgingEndDate' => 'after_or_equal']);

    $pcare = $this->mock(PcareClient::class);
    $pcare->shouldReceive('bridgingParticipant')->once()->with('0000000000001')->andThrow(new RuntimeException('Lookup PCare gagal.'));
    $page->call('openBridgingForm')->assertSet('bridgingFormOpen', false)
        ->assertDispatched('toast-show', slots: ['text' => 'Pengecekan peserta PCare gagal. Silakan coba lagi atau periksa Log Bridging.', 'heading' => 'Data Bridging belum dapat dibuka']);

    $db->table('pasien')->where('no_rkm_medis', '000001')->update(['no_peserta' => '123']);
    $page->call('openBridgingForm')->assertSet('bridgingFormOpen', false)
        ->assertDispatched('toast-show', slots: ['text' => 'No. Peserta pasien belum tersedia atau bukan 13 digit.', 'heading' => 'Data Bridging belum dapat dibuka']);
});

test('the CPPT referral print view uses the visit referral and restricts access by doctor', function (): void {
    $db = DB::connection('khanza');
    $schema = $db->getSchemaBuilder();
    $schema->table('reg_periksa', function (Blueprint $table): void {
        $table->string('umurdaftar')->nullable();
        $table->string('sttsumur')->nullable();
    });
    foreach ([
        'setting' => ['nama_instansi', 'kode_ppk', 'kabupaten', 'aktifkan'],
        'dokter' => ['kd_dokter', 'nm_dokter'],
        'pcare_rujuk_subspesialis' => ['no_rawat', 'no_rkm_medis', 'noKunjungan', 'noKartu', 'tglDaftar',
            'tglEstRujuk', 'nmSubSpesialis', 'nmPPK', 'nmDiag1', 'alasanTACC', 'jadwalFaskes'],
    ] as $table => $columns) {
        $schema->create($table, function (Blueprint $table) use ($columns): void {
            foreach ($columns as $column) {
                $table->string($column)->nullable();
            }
        });
    }
    $noRawat = cpptVisit();
    $rm = $db->table('reg_periksa')->where('no_rawat', $noRawat)->value('no_rkm_medis');
    $db->table('setting')->insert(['nama_instansi' => 'Klinik Uji', 'kode_ppk' => 'P01', 'kabupaten' => 'Kota Uji', 'aktifkan' => 'Yes']);
    $db->table('pcare_rujuk_subspesialis')->insert([
        'no_rawat' => $noRawat, 'no_rkm_medis' => $rm, 'noKunjungan' => 'RUJUKAN-UJI-01', 'tglDaftar' => '2026-11-26',
        'nmSubSpesialis' => 'Penyakit Dalam', 'nmPPK' => 'Faskes Tujuan Uji',
    ]);
    $url = route('rawat-jalan.cppt.referral', ['visit' => $noRawat]);

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D02']))->get($url)->assertNotFound();
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01']))
        ->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('RUJUKAN-UJI-01')->assertSee('Faskes Tujuan Uji')->assertSee('Surat Rujukan Balik')
        ->assertSee('23/02/2027');
});

test('CPPT opens iCare for the signed-in doctor using the scoped patient and doctor credentials', function () {
    $visit = cpptVisit();
    Schema::connection('khanza')->create('dokter', function (Blueprint $table): void {
        $table->string('kd_dokter')->primary();
        $table->string('user_key');
        $table->string('pass_icare');
    });
    $db = DB::connection('khanza');
    $db->table('dokter')->insert(['kd_dokter' => 'D01', 'user_key' => 'doctor-fixture', 'pass_icare' => 'secret-fixture']);
    $db->table('pasien')->update(['no_peserta' => '0000000000001']);
    foreach (['antrean_terkirim_bpjs', 'antrean_fktp_attendances'] as $table) {
        Schema::connection('khanza')->create($table, fn (Blueprint $table) => $table->string('no_rawat'));
    }
    $url = 'https://mobile-faskes.bpjs-kesehatan.go.id/IHS/historyfaskes?token=fixture';
    $pcare = $this->mock(PcareClient::class);
    $pcare->shouldReceive('icareHistory')->once()->ordered()
        ->with('0000000000001', 'doctor-fixture', 'secret-fixture')
        ->andThrow(ValidationException::withMessages(['icare' => 'Peserta belum dilayani']));
    $pcare->shouldReceive('icareHistory')->once()->ordered()
        ->with('0000000000001', 'doctor-fixture', 'secret-fixture')->andReturn($url);

    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Livewire::test('rawat-jalan.cppt', ['section' => 'pemeriksaan', 'visitNumber' => $visit])
        ->assertDontSee('Cek iCare')->call('checkIcare')->assertForbidden();

    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01', 'khanza_staff_code' => 'D01']));
    $this->get(route('rawat-jalan.cppt', ['section' => 'icare', 'visit' => $visit]))->assertOk();
    $page = Livewire::test('rawat-jalan.cppt', ['section' => 'icare', 'visitNumber' => $visit])
        ->assertSeeInOrder(['No. Rawat', $visit, 'No. RM', '000001', 'Nama Pasien', 'Pasien CPPT Uji'])
        ->assertDontSee('No. Peserta')->assertSee('Ambil antrean')->assertSee('Panggil')
        ->assertSee('Cek Riwayat Perawatan iCare')->assertDontSee('secret-fixture')
        ->call('checkIcare')->assertReturned(null)->assertSet('icareChecked', false);

    $db->table('antrean_terkirim_bpjs')->insert(['no_rawat' => $visit]);
    $page->call('checkIcare')->assertReturned(null);
    $db->table('antrean_fktp_attendances')->insert(['no_rawat' => $visit]);
    $page->call('checkIcare')->assertReturned(null)->assertDispatched('toast-show', slots: [
        'text' => 'Peserta belum dilayani', 'heading' => 'iCare belum dapat dibuka',
    ])
        ->call('checkIcare')->assertReturned($url)->assertSet('icareChecked', true);
});

test('doctors cannot open CPPT for another doctor by changing the visit URL', function () {
    $visit = cpptVisit('D02');
    $doctor = User::factory()->create([
        'khanza_doctor_code' => 'D01',
        'khanza_staff_code' => 'D01',
    ]);

    $this->actingAs($doctor)
        ->get(route('rawat-jalan.cppt', ['section' => 'pemeriksaan', 'visit' => $visit]))
        ->assertNotFound();
});

test('Khanza admins can create an examination for a selected active doctor', function () {
    $visit = cpptVisit();
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Schema::connection('khanza')->create('dokter', function (Blueprint $table): void {
        $table->string('kd_dokter')->primary();
        $table->string('nm_dokter');
        $table->string('status');
    });
    DB::connection('khanza')->table('dokter')->insert([
        ['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Pemeriksa Uji', 'status' => '1'],
        ['kd_dokter' => 'D02', 'nm_dokter' => 'Dokter Nonaktif Uji', 'status' => '0'],
    ]);
    DB::connection('khanza')->table('pegawai')->insert(['nik' => 'D01', 'nama' => 'Dokter Pemeriksa Uji']);

    Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'diagnosa'])
        ->assertSee('Cari diagnosa')
        ->call('showTab', 'data')
        ->assertSee('Belum ada data untuk kunjungan ini.');

    Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'pemeriksaan'])
        ->assertSee('Pilih dokter pemeriksa')
        ->assertDontSee('Masuk dengan akun dokter atau perawat')
        ->call('saveExamination')->assertHasErrors('examination')
        ->call('openExaminerPicker')->assertSee('Dokter Pemeriksa Uji')->assertDontSee('Dokter Nonaktif Uji')
        ->call('selectExaminer', 'D01')->assertSet('selectedExaminerName', 'Dokter Pemeriksa Uji')
        ->set('notes.keluhan', 'Pemeriksaan dicatat admin')
        ->call('saveExamination')->assertHasNoErrors()
        ->call('editExamination', '2026-11-26', '01:15:42')
        ->assertForbidden();
    $this->assertDatabaseHas('pemeriksaan_ralan', [
        'no_rawat' => $visit, 'nip' => 'D01', 'keluhan' => 'Pemeriksaan dicatat admin',
    ], 'khanza');
});

test('the CPPT save action stores selected diagnoses in order and ignores duplicates', function () {
    $visit = cpptVisit();
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01', 'khanza_staff_code' => 'D01']));
    DB::connection('khanza')->table('penyakit')->insert([
        ['kd_penyakit' => 'A01', 'nm_penyakit' => 'Diagnosa Pertama'],
        ['kd_penyakit' => 'B02', 'nm_penyakit' => 'Diagnosa Kedua'],
    ]);

    Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'diagnosa'])
        ->call('saveCatalog', [['code' => 'B02', 'nonSpesialis' => false], ['code' => 'A01', 'nonSpesialis' => true]])
        ->assertHasNoErrors()
        ->assertSet('tab', 'data')
        ->assertSee('Diagnosa Kedua')
        ->assertDispatched('cppt-catalog-saved')
        ->call('showTab', 'input')
        ->call('saveCatalog', [['code' => 'B02']])
        ->assertHasErrors('catalog');

    $this->assertDatabaseHas('diagnosa_pasien', ['no_rawat' => $visit, 'kd_penyakit' => 'B02', 'prioritas' => 1, 'nonSpesialis' => 'false'], 'khanza');
    $this->assertDatabaseHas('diagnosa_pasien', ['no_rawat' => $visit, 'kd_penyakit' => 'A01', 'prioritas' => 2, 'nonSpesialis' => 'true'], 'khanza');
    $this->assertDatabaseCount('diagnosa_pasien', 2, 'khanza');
});

test('the CPPT save action needs directions and stores the prescription header and medicine together', function () {
    $visit = cpptVisit();
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01', 'khanza_staff_code' => 'D01']));
    DB::connection('khanza')->table('pegawai')->insert(['nik' => 'D01', 'nama' => 'Dokter Uji']);
    DB::connection('khanza')->table('databarang')->insert([
        'kode_brng' => 'O01', 'nama_brng' => 'Obat Uji', 'kode_sat' => 'TAB', 'status' => '1',
    ]);

    $exam = Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'pemeriksaan'])
        ->set('notes.keluhan', 'Keluhan pasien')
        ->set('examTime', '09:00:00')
        ->call('saveExamination')
        ->assertHasNoErrors();
    $exam->set('notes.keluhan', 'Pemeriksaan berikutnya')
        ->set('examTime', '10:00:00')
        ->call('saveExamination')
        ->assertHasNoErrors();

    $examinations = DB::connection('khanza')->table('pemeriksaan_ralan');
    $otherStaffExam = (array) (clone $examinations)->where('no_rawat', $visit)->where('jam_rawat', '10:00:00')->first();
    $examinations->insert(array_replace($otherStaffExam, ['nip' => 'N01', 'jam_rawat' => '11:00:00', 'rtl' => 'Plan perawat']));

    $component = Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'resep'])
        ->assertSet('prescriptionNumber', '202611260001')
        ->call('saveCatalog', [['code' => 'O01', 'quantity' => 2.5, 'directions' => '']])
        ->assertHasErrors('catalog');
    $this->assertDatabaseCount('resep_obat', 0, 'khanza');
    $component->call('saveCatalog', [['code' => 'O01', 'quantity' => 2.5, 'directions' => 'Aturan pakai uji']])
        ->assertHasNoErrors()
        ->assertSet('tab', 'data')
        ->assertSee('Aturan pakai uji')
        ->assertDispatched('toast-show', dataset: ['variant' => 'success']);

    $this->assertDatabaseHas('resep_obat', ['no_resep' => '202611260001', 'no_rawat' => $visit, 'kd_dokter' => 'D01', 'status' => 'ralan'], 'khanza');
    $this->assertDatabaseHas('resep_dokter', ['no_resep' => '202611260001', 'kode_brng' => 'O01', 'jml' => 2.5], 'khanza');
    $this->assertDatabaseHas('pemeriksaan_ralan', ['no_rawat' => $visit, 'nip' => 'D01', 'jam_rawat' => '10:00:00',
        'rtl' => "- Resep :\nObat Uji Jumlah 2.5 Aturan Pakai Aturan pakai uji"], 'khanza');
    $this->assertDatabaseHas('pemeriksaan_ralan', ['no_rawat' => $visit, 'nip' => 'D01', 'jam_rawat' => '09:00:00', 'rtl' => ''], 'khanza');
    $this->assertDatabaseHas('pemeriksaan_ralan', ['no_rawat' => $visit, 'nip' => 'N01', 'rtl' => 'Plan perawat'], 'khanza');
    DB::connection('khanza')->table('resep_dokter')->insert([
        'no_resep' => '202611260001', 'kode_brng' => 'O02', 'jml' => 1, 'aturan_pakai' => 'Item kedua',
    ]);

    $component->call('showTab', 'data')
        ->assertSee('Pilih obat Obat Uji dari resep 202611260001')
        ->assertSee('Pilih obat O02 dari resep 202611260001')
        ->set('selectedRecords', ['202611260001|O01'])
        ->call('confirmDeletion')
        ->call('deleteSelected')
        ->assertHasNoErrors()
        ->assertDontSee('Aturan pakai uji')
        ->assertSee('Item kedua')
        ->assertDispatched('toast-show', dataset: ['variant' => 'danger']);

    $this->assertDatabaseCount('resep_obat', 1, 'khanza');
    $this->assertDatabaseCount('resep_dokter', 1, 'khanza');
    $this->assertDatabaseHas('resep_dokter', ['no_resep' => '202611260001', 'kode_brng' => 'O02'], 'khanza');

    $component->set('selectedRecords', ['202611260001|O02'])
        ->call('confirmDeletion')
        ->call('deleteSelected')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('resep_obat', 0, 'khanza');
    $this->assertDatabaseCount('resep_dokter', 0, 'khanza');
});

test('CPPT diagnosis deletion requires confirmation and updates the remaining priorities', function () {
    $visit = cpptVisit();
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01', 'khanza_staff_code' => 'D01']));
    $db = DB::connection('khanza');
    foreach (['A01', 'B02', 'C03'] as $index => $code) {
        $db->table('diagnosa_pasien')->insert([
            'no_rawat' => $visit, 'kd_penyakit' => $code, 'status' => 'Ralan',
            'prioritas' => $index + 1, 'status_penyakit' => 'Baru',
        ]);
    }

    $component = Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'diagnosa'])
        ->call('showTab', 'data')
        ->assertSee('Pilih diagnosa A01')
        ->set('selectedRecords', ['A01', 'B02'])
        ->call('confirmDeletion')
        ->assertSet('pendingDeletion', ['A01', 'B02']);

    $this->assertDatabaseCount('diagnosa_pasien', 3, 'khanza');

    $component->call('deleteSelected')->assertHasNoErrors()->assertSet('selectedRecords', []);
    $this->assertDatabaseCount('diagnosa_pasien', 1, 'khanza');
    $this->assertDatabaseHas('diagnosa_pasien', ['kd_penyakit' => 'C03', 'prioritas' => 1], 'khanza');
});

test('CPPT prescription deletion rolls back the batch if one prescription was validated or dispensed', function (string $column, string $message) {
    $visit = cpptVisit();
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01', 'khanza_staff_code' => 'D01']));
    DB::connection('khanza')->table('resep_obat')->insert([
        ['no_resep' => '202611260001', 'no_rawat' => $visit, 'kd_dokter' => 'D01', 'status' => 'ralan', $column => '0000-00-00'],
        ['no_resep' => '202611260002', 'no_rawat' => $visit, 'kd_dokter' => 'D01', 'status' => 'ralan', $column => '2026-11-26'],
    ]);
    DB::connection('khanza')->table('resep_dokter')->insert([
        ['no_resep' => '202611260001', 'kode_brng' => 'O01', 'jml' => 1, 'aturan_pakai' => 'Uji'],
        ['no_resep' => '202611260002', 'kode_brng' => 'O01', 'jml' => 1, 'aturan_pakai' => 'Uji'],
    ]);

    Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'resep'])
        ->call('showTab', 'data')
        ->set('selectedRecords', ['202611260001|O01', '202611260002|O01'])
        ->call('confirmDeletion')
        ->call('deleteSelected')
        ->assertHasErrors('deletion')
        ->assertSee($message);

    $this->assertDatabaseCount('resep_obat', 2, 'khanza');
    $this->assertDatabaseCount('resep_dokter', 2, 'khanza');
})->with([
    'validasi farmasi' => ['tgl_perawatan', 'Resep sudah divalidasi Farmasi dan tidak dapat dihapus.'],
    'penyerahan resep' => ['tgl_penyerahan', 'Resep sudah diserahkan dan tidak dapat dihapus.'],
]);

test('a colliding prescription number does not add any medicine lines', function () {
    $visit = cpptVisit();
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01', 'khanza_staff_code' => 'D01']));
    $db = DB::connection('khanza');
    $db->table('databarang')->insert(['kode_brng' => 'O01', 'nama_brng' => 'Obat Uji', 'kode_sat' => 'TAB', 'status' => '1']);
    $component = Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'resep']);
    $db->table('resep_obat')->insert(['no_resep' => '202611260001']);

    $component->call('saveCatalog', [['code' => 'O01', 'quantity' => 2, 'directions' => 'Aturan pakai uji']])
        ->assertHasErrors('catalog')
        ->assertSee('No. Resep sudah dipakai');

    $this->assertDatabaseCount('resep_dokter', 0, 'khanza');
});

test('the prescription save button targets the catalog form and saving generates a number for the chosen date', function () {
    $visit = cpptVisit();
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01', 'khanza_staff_code' => 'D01']));
    DB::connection('khanza')->table('databarang')->insert([
        'kode_brng' => 'O01', 'nama_brng' => 'Obat Uji', 'kode_sat' => 'TAB', 'status' => '1',
    ]);

    Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'resep'])
        ->assertSee('id="cppt-catalog-form"', escape: false)
        ->assertSee('form="cppt-catalog-form"', escape: false)
        ->set('examDate', '2026-11-27')
        ->assertSet('prescriptionNumber', null)
        ->call('saveCatalog', [['code' => 'O01', 'quantity' => 1, 'directions' => 'Aturan pakai uji']])
        ->assertHasNoErrors()
        ->assertSet('tab', 'data')
        ->assertSee('202611270001');

    $this->assertDatabaseHas('resep_obat', ['no_resep' => '202611270001', 'no_rawat' => $visit], 'khanza');
    $this->assertDatabaseHas('resep_dokter', ['no_resep' => '202611270001', 'kode_brng' => 'O01'], 'khanza');
});

test('the authenticated CPPT catalog searches PCare on demand and returns only active medicines', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $khanza = DB::connection('khanza');
    $khanza->table('databarang')->insert([
        ['kode_brng' => 'O01', 'nama_brng' => 'Obat Aktif', 'kode_sat' => 'TAB', 'status' => '1'],
        ['kode_brng' => 'O02', 'nama_brng' => 'Obat Nonaktif', 'kode_sat' => 'TAB', 'status' => '0'],
    ]);

    $diagnoses = route('rawat-jalan.cppt.catalog', ['type' => 'diagnoses']);
    $item = ['code' => 'R50', 'name' => 'Demam dari PCare', 'nonSpesialis' => true];
    $pcare = Mockery::mock(PcareClient::class);
    $pcare->shouldReceive('diagnosisReferences')->once()->with('Demam')->andReturn([$item]);
    $pcare->shouldReceive('diagnosisReferences')->once()->with('R50')->andThrow(new RuntimeException('PCare unavailable'));
    $this->app->instance(PcareClient::class, $pcare);

    $this->getJson($diagnoses)->assertExactJson(['items' => []]);
    $this->getJson($diagnoses.'?q=Demam')->assertOk()->assertExactJson(['items' => [$item]]);
    $this->getJson($diagnoses.'?q=R50')->assertServiceUnavailable();
    $this->getJson(route('rawat-jalan.cppt.catalog', ['type' => 'medicines']))
        ->assertExactJson(['items' => [['code' => 'O01', 'name' => 'Obat Aktif', 'unit' => 'TAB']]]);
});

test('CPPT exposes directions from the Khanza master to authorized accounts only', function () {
    $url = route('rawat-jalan.cppt.catalog', ['type' => 'directions']);
    $this->getJson($url)->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
    DB::connection('khanza')->table('master_aturan_pakai')->insert([
        ['aturan' => 'Aturan uji B'], ['aturan' => ''], ['aturan' => 'Aturan uji A'], ['aturan' => null],
    ]);

    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->getJson($url)->assertExactJson(['items' => [
            ['code' => 'Aturan uji A', 'name' => 'Aturan uji A'],
            ['code' => 'Aturan uji B', 'name' => 'Aturan uji B'],
        ]]);
});

test('prescription suggestions reset each day and stock comes from the assigned outpatient depot', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $visit = cpptVisit();
    $khanza = DB::connection('khanza');
    $khanza->table('set_depo_ralan')->insert(['kd_poli' => 'U01', 'kd_bangsal' => 'APJ']);
    $khanza->table('set_lokasi')->insert(['kd_bangsal' => 'UTM']);
    $khanza->table('gudangbarang')->insert([
        ['kode_brng' => 'O01', 'kd_bangsal' => 'APJ', 'stok' => 7],
        ['kode_brng' => 'O01', 'kd_bangsal' => 'UTM', 'stok' => 100],
    ]);
    $khanza->table('resep_obat')->insert([
        ['no_resep' => '202611250999'],
        ['no_resep' => '202611260195'],
        ['no_resep' => '202611260190'],
    ]);

    expect(app(CpptCatalog::class)->stock('U01'))->toBe(['depot' => 'APJ', 'items' => ['O01' => 7.0]]);

    Livewire::test('rawat-jalan.cppt', ['visitNumber' => $visit, 'section' => 'resep'])
        ->assertSet('prescriptionNumber', '202611260196')
        ->assertDontSee('Stok depo APJ')
        ->assertSee('Cari obat')
        ->set('examDate', '2026-11-27')
        ->assertSet('prescriptionNumber', null)
        ->call('generatePrescriptionNumber')
        ->assertSet('prescriptionNumber', '202611270001');

    $this->assertDatabaseCount('resep_obat', 3, 'khanza');
});
