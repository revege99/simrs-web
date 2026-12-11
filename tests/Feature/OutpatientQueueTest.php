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
    $schema->create('maping_poliklinik_pcare', function (Blueprint $table): void {
        $table->string('kd_poli_rs')->primary();
        $table->string('polisakit');
    });
    DB::connection('khanza')->table('maping_poliklinik_pcare')->insert([
        ['kd_poli_rs' => 'U01', 'polisakit' => 'true'],
        ['kd_poli_rs' => 'U02', 'polisakit' => 'true'],
        ['kd_poli_rs' => 'ONL', 'polisakit' => 'false'],
    ]);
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
    $khanza->table('reg_periksa')->where('no_rawat', '2026/11/26/000002')->update(['stts' => 'Batal']);
    $khanza->getSchemaBuilder()->create('sumber_antrean', function (Blueprint $table): void {
        $table->string('no_rawat', 17)->primary();
        $table->enum('sumber', ['MJKN', 'Bridging']);
    });
    $khanza->table('sumber_antrean')->insert(['no_rawat' => '2026/11/26/000001', 'sumber' => 'MJKN']);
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
        ->assertSee(route('rawat-jalan.cppt', ['section' => 'pemeriksaan', 'visit' => '2026/11/26/000001', 'check_queue_call' => 1]))
        ->assertSee(route('rawat-jalan.billing', ['tab' => 'tagihan', 'visit' => '2026/11/26/000001']));

    Livewire::test('rawat-jalan.queue')
        ->assertSee('Pasien Prolanis Uji')
        ->assertSee('Pasien Tanpa Program')
        ->assertSee('Sumber')->assertSee('MJKN')
        ->assertSee('bg-amber-300!')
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

test('online and sick clinic visits are separated and calling is disabled online', function (): void {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    addOutpatientVisit('000001', 'Pasien Poli Sakit', 'D01');
    addOutpatientVisit('000002', 'Pasien Poli Online', 'D01', 'ONL');
    addOutpatientVisit('000003', 'Pasien Tanpa Mapping', 'D01', 'NONE');

    $this->get(route('rawat-jalan.index'))->assertOk()
        ->assertSee('Pasien Poli Sakit')->assertDontSee('Pasien Poli Online')->assertDontSee('Pasien Tanpa Mapping');
    $this->get(route('kunjungan-online.index'))->assertOk()
        ->assertSee('Pasien Poli Online')->assertDontSee('Pasien Poli Sakit')->assertDontSee('Pasien Tanpa Mapping')
        ->assertDontSee('Panggil Next')->assertDontSee('outpatient-call-visit');
    Livewire::test('rawat-jalan.queue', ['online' => true])->call('prepareCall', 'next')->assertForbidden();
});

test('queue notifications count only overdue uncalled outpatient visits for the signed-in doctor', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 26)->setTime(8, 40));
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01']));
    $db = DB::connection('khanza');
    $schema = $db->getSchemaBuilder();
    $schema->create('antrean_terkirim_bpjs', fn (Blueprint $table) => $table->string('no_rawat'));
    $schema->create('antrean_fktp_attendances', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->dateTime('waktu_hadir')->nullable();
    });
    foreach (['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'] as $table) {
        $schema->create($table, fn (Blueprint $table) => $table->string('no_rawat')->primary());
    }
    addOutpatientVisit('000001', 'Pasien Tepat Sepuluh Menit', 'D01');
    addOutpatientVisit('000002', 'Pasien Belum Sepuluh Menit', 'D01');
    addOutpatientVisit('000003', 'Pasien Sudah Dipanggil', 'D01');
    addOutpatientVisit('000004', 'Pasien Tanpa Antrean BPJS', 'D01');
    addOutpatientVisit('000005', 'Pasien Online Uji', 'D01', 'ONL');
    addOutpatientVisit('000006', 'Pasien Batal Uji', 'D01');
    addOutpatientVisit('000007', 'Pasien Dokter Lain', 'D02');
    addOutpatientVisit('000008', 'Pasien Kemarin', 'D01', 'U01', '2026-11-25');
    $db->table('reg_periksa')->where('no_rawat', '2026/11/26/000002')->update(['jam_reg' => '08:30:01']);
    $db->table('reg_periksa')->where('no_rawat', '2026/11/26/000006')->update(['stts' => 'Batal']);
    foreach (['000001', '000001', '000002', '000003', '000005', '000006', '000007'] as $number) {
        $db->table('antrean_terkirim_bpjs')->insert(['no_rawat' => '2026/11/26/'.$number]);
    }
    $db->table('antrean_terkirim_bpjs')->insert(['no_rawat' => '2026/11/25/000008']);
    $db->table('antrean_fktp_attendances')->insert(['no_rawat' => '2026/11/26/000003']);

    $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['Notifikasi antrean', 'Cari modul']);
    $bell = Livewire::test('queue-notifications')
        ->assertSee('1 pasien menunggu')->assertDontSee('Pasien Tepat Sepuluh Menit')
        ->call('openNotifications')->assertSee('Pasien Tepat Sepuluh Menit')
        ->assertSee(route('rawat-jalan.cppt', ['section' => 'pemeriksaan', 'visit' => '2026/11/26/000001']))
        ->assertSee('10 menit')->assertDontSee('Pasien Belum Sepuluh Menit')
        ->assertDontSee('Pasien Sudah Dipanggil')->assertDontSee('Pasien Tanpa Antrean BPJS')
        ->assertDontSee('Pasien Online Uji')->assertDontSee('Pasien Batal Uji')
        ->assertDontSee('Pasien Dokter Lain')->assertDontSee('Pasien Kemarin');

    $db->table('antrean_fktp_attendances')->insert(['no_rawat' => '2026/11/26/000001']);
    $bell->call('$refresh')->assertDontSee('Pasien Tepat Sepuluh Menit')
        ->assertSee('Tidak ada pasien yang melewati batas waktu tunggu.');
});

test('service notifications age from confirmed attendance and clear for any PCare visit type', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 26)->setTime(9, 0));
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01']));
    $db = DB::connection('khanza');
    $schema = $db->getSchemaBuilder();
    $schema->create('antrean_terkirim_bpjs', fn (Blueprint $table) => $table->string('no_rawat'));
    $schema->create('antrean_fktp_attendances', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->dateTime('waktu_hadir')->nullable();
    });
    $tables = ['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'];
    foreach ([null, ...$tables, null, null] as $index => $table) {
        $number = sprintf('%06d', $index + 1);
        $visit = '2026/11/26/'.$number;
        addOutpatientVisit($number, 'Layanan Uji '.$number, 'D01');
        $db->table('antrean_fktp_attendances')->insert([
            'no_rawat' => $visit,
            'waktu_hadir' => match ($index) {
                4 => '2026-11-26 08:50:01',
                5 => null,
                default => '2026-11-26 08:50:00',
            },
        ]);
        if ($table !== null) {
            $schema->create($table, fn (Blueprint $table) => $table->string('no_rawat')->primary());
            $db->table($table)->insert(['no_rawat' => $visit]);
        }
    }

    $bell = Livewire::test('queue-notifications')->assertSee('1 pasien menunggu')
        ->call('openNotifications')->assertSee('Waktu Layanan Poli')->assertSee('Layanan Uji 000001')
        ->assertSee(route('rawat-jalan.cppt', ['section' => 'bridging', 'visit' => '2026/11/26/000001']))
        ->assertDontSee('Layanan Uji 000002')->assertDontSee('Layanan Uji 000003')->assertDontSee('Layanan Uji 000004')
        ->assertDontSee('Layanan Uji 000005')->assertDontSee('Layanan Uji 000006');
    $db->table('pcare_rujuk_khusus')->insert(['no_rawat' => '2026/11/26/000001']);
    $bell->call('$refresh')->assertDontSee('Layanan Uji 000001');
});

test('outpatient search is live while the date, doctor and clinic filters wait for submission', function () {
    $this->actingAs(User::factory()->create());
    addOutpatientVisit('000001', 'Pasien Hari Ini', 'D01');
    addOutpatientVisit('000002', 'Pasien Lama', 'D02', 'U02', '2026-11-25');
    addOutpatientVisit('000003', 'Pasien Poli Lain', 'D02', 'U01', '2026-11-25');
    addOutpatientVisit('000004', 'Pasien di Tanggal Lain', 'D02', 'U02');

    Livewire::test('rawat-jalan.queue')
        ->assertSet('filterStartDate', '2026-11-26')
        ->assertSee('wire:model="filterEndDate"', escape: false)
        ->assertSee('Pasien Hari Ini')
        ->assertDontSee('Pasien Lama')
        ->set('filterStartDate', '2026-11-25')
        ->set('filterEndDate', '2026-11-25')
        ->set('filterDoctorCode', 'D02')
        ->set('filterClinicCode', 'U02')
        ->set('filterSearch', 'pasien lama')
        ->assertDontSee('Pasien Lama')
        ->call('applyVisitFilters')
        ->assertSet('filterEndDate', '2026-11-25')
        ->assertSee('Pasien Lama')
        ->set('filterSearch', '')
        ->assertSee('Pasien Lama')
        ->assertDontSee('Pasien Hari Ini')
        ->assertDontSee('Pasien Poli Lain')
        ->assertDontSee('Pasien di Tanggal Lain');
});

test('the outpatient date range survives reopening and resets after logout', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    addOutpatientVisit('000001', 'Pasien Akhir Periode', 'D01');
    addOutpatientVisit('000002', 'Pasien Awal Periode', 'D01', date: '2026-11-25');
    addOutpatientVisit('000003', 'Pasien Sebelum Periode', 'D01', date: '2026-11-24');

    Livewire::test('rawat-jalan.queue')
        ->set('filterStartDate', '2026-11-25')
        ->set('filterEndDate', '2026-11-26')
        ->call('applyVisitFilters')
        ->assertSee('Pasien Awal Periode')
        ->assertSee('Pasien Akhir Periode')
        ->assertDontSee('Pasien Sebelum Periode')
        ->set('filterEndDate', '2026-11-24')
        ->call('applyVisitFilters')
        ->assertDispatched('toast-show', dataset: ['variant' => 'danger']);

    Livewire::test('rawat-jalan.queue')
        ->assertSet('filterStartDate', '2026-11-25')
        ->assertSet('filterEndDate', '2026-11-26');

    $this->post(route('logout'))->assertSessionMissing('visit_filters');
    $this->actingAs($user);
    Livewire::test('rawat-jalan.queue')
        ->assertSet('filterStartDate', '2026-11-26')
        ->assertSet('filterEndDate', '2026-11-26');
});

test('the display menu opens the queue display in a new tab for authorized users', function () {
    $displayLink = 'href="'.route('rawat-jalan.queue-display').'"';
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))->assertOk()->assertDontSee($displayLink, escape: false);

    $this->actingAs(User::factory()->create(['khanza_admin' => true]))
        ->get(route('dashboard'))->assertOk()
        ->assertSee($displayLink.' x-show=', escape: false)
        ->assertSee('target="_blank" rel="noopener noreferrer"', escape: false);
});

test('a doctor can set a valid status for their own outpatient visit', function (): void {
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01']));
    addOutpatientVisit('000001', 'Pasien Sendiri', 'D01');
    addOutpatientVisit('000002', 'Pasien Dokter Lain', 'D02');

    Livewire::test('rawat-jalan.queue')->call('openVisitStatus', '2026/11/26/000002')->assertNotFound();
    Livewire::test('rawat-jalan.queue')->call('openVisitStatus', '2026/11/26/000001')
        ->assertSee('Set Status Kunjungan')->assertSet('visitStatus', 'Belum')
        ->set('visitStatus', 'Tidak Valid')->call('saveVisitStatus')->assertHasErrors('visitStatus')
        ->set('visitStatus', 'Sudah')->call('saveVisitStatus')->assertHasNoErrors()->assertSet('statusSelection', null);
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => '2026/11/26/000001', 'stts' => 'Sudah'], 'khanza');
    $this->assertDatabaseHas('reg_periksa', ['no_rawat' => '2026/11/26/000002', 'stts' => 'Belum'], 'khanza');
});

test('PCare waiting time uses the earliest send with code 200 or 201 and limits doctors to their own visits', function () {
    $schema = Schema::connection('khanza');
    $schema->create('antrean_terkirim_bpjs', function (Blueprint $table): void {
        $table->id();
        $table->string('no_rawat');
        $table->dateTime('tgl_kirim');
        $table->unsignedInteger('status_code');
    });
    $schema->create('antrean_fktp_attendances', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->dateTime('waktu_hadir')->nullable();
        $table->dateTime('waktu_tidak_hadir')->nullable();
        $table->unsignedBigInteger('waktu_payload')->nullable();
    });
    addOutpatientVisit('000001', 'Pasien Dipanggil', 'D01');
    addOutpatientVisit('000002', 'Pasien Tanpa Log', 'D01');
    addOutpatientVisit('000003', 'Pasien Dokter Lain', 'D02');
    addOutpatientVisit('000004', 'Pasien Batal Uji', 'D01');
    $db = DB::connection('khanza');
    $visit = '2026/11/26/000001';
    $db->table('reg_periksa')->where('no_rawat', '2026/11/26/000004')->update(['stts' => 'Batal']);
    $db->table('penjab')->insert(['kd_pj' => 'P02', 'png_jawab' => 'Penjamin Kedua']);
    $db->table('reg_periksa')->where('no_rawat', '2026/11/26/000002')->update(['kd_pj' => 'P02']);
    $db->table('antrean_terkirim_bpjs')->insert([
        ['no_rawat' => $visit, 'tgl_kirim' => '2026-11-26 07:10:01', 'status_code' => 400],
        ['no_rawat' => $visit, 'tgl_kirim' => '2026-11-26 07:15:02', 'status_code' => 201],
        ['no_rawat' => $visit, 'tgl_kirim' => '2026-11-26 07:18:04', 'status_code' => 200],
        ['no_rawat' => $visit, 'tgl_kirim' => '2026-11-26 07:28:07', 'status_code' => 200],
    ]);
    $db->table('antrean_fktp_attendances')->insert([
        'no_rawat' => $visit, 'waktu_tidak_hadir' => '2026-11-26 07:43:22', 'waktu_payload' => 1795653802000,
    ]);

    $this->actingAs(User::factory()->create())->get(route('pcare.waiting-time'))->assertForbidden();
    config(['simrs.khanza_auth.enabled' => true]);
    $doctor = User::factory()->create([
        'khanza_identity' => hash('sha256', 'fixture-waiting-time-doctor'), 'khanza_doctor_code' => 'D01',
    ]);
    $this->actingAs($doctor)->get(route('dashboard'))->assertOk()->assertSee('Waktu Tunggu PCare');
    $this->get(route('pcare.waiting-time'))->assertOk();

    Livewire::test('menu.waktu-tunggu-pcare')
        ->assertDontSee('Pasien Batal Uji')
        ->assertSee('Pasien Dipanggil')->assertSee('Pasien Tanpa Log')->assertDontSee('Pasien Dokter Lain')
        ->assertSeeInOrder(['07:15:02', '07:43:22', 'Tidak Hadir', '1795653802000'])
        ->assertDontSee('07:10:01')->assertDontSee('07:18:04')->assertDontSee('07:28:07')
        ->set('filterDoctorCode', 'D02')->call('applyVisitFilters')
        ->assertSet('filterDoctorCode', 'D01')->assertDontSee('Pasien Dokter Lain')
        ->set('filterPayerCode', 'P02')->assertSee('Pasien Dipanggil')
        ->call('applyVisitFilters')->assertSee('Pasien Tanpa Log')->assertDontSee('Pasien Dipanggil');

    Livewire::test('menu.waktu-tunggu-pcare')->assertSet('filterPayerCode', 'P02')
        ->assertDontSee('Pasien Dipanggil')
        ->set('filterPayerCode', '')->call('applyVisitFilters')->assertSee('Pasien Dipanggil');
});

test('Waktu Layanan Poli uses existing PCare creation timestamps where available', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 26)->setTime(9, 0));
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $schema = Schema::connection('khanza');
    $db = DB::connection('khanza');
    $schema->create('antrean_fktp_attendances', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->dateTime('waktu_hadir')->nullable();
        $table->dateTime('waktu_tidak_hadir')->nullable();
    });
    foreach (['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'] as $index => $source) {
        $sequence = sprintf('%06d', $index + 1);
        $noRawat = '2026/11/26/'.$sequence;
        addOutpatientVisit($sequence, 'Pasien Layanan '.$index, 'D01');
        $schema->create($source, function (Blueprint $table) use ($index): void {
            $table->string('no_rawat')->primary();
            $table->timestamp('created_at')->nullable();
            if ($index === 0) {
                $table->string('status');
            }
        });
        $service = match ($index) {
            0 => ['status' => 'Terkirim', 'created_at' => '2026-11-26 08:20:00'],
            1 => ['created_at' => '2026-11-26 08:21:00'],
            default => ['created_at' => '2026-11-26 08:22:00'],
        };
        $db->table($source)->insert(['no_rawat' => $noRawat] + $service);
        $db->table('antrean_fktp_attendances')->insert(['no_rawat' => $noRawat, 'waktu_hadir' => '2026-11-26 08:00:00']);
    }

    $this->get(route('dashboard'))->assertOk()->assertSee('Waktu Layanan Poli');
    addOutpatientVisit('000004', 'Pasien Batal Uji', 'D01');
    $db->table('reg_periksa')->where('no_rawat', '2026/11/26/000004')->update(['stts' => 'Batal']);
    addOutpatientVisit('000005', 'Pasien Rujukan Lama', 'D01');
    $db->table('pcare_rujuk_subspesialis')->insert(['no_rawat' => '2026/11/26/000005']);
    $this->get(route('pcare.service-time'))->assertOk()->assertSee('Jam Kunjungan')->assertDontSee('Waktu Payload');
    $page = Livewire::test('menu.waktu-tunggu-pcare', ['serviceTime' => true])
        ->assertDontSee('Pasien Batal Uji')
        ->assertSee('08:00:00')->assertSee('08:20:00')->assertSee('08:21:00')->assertSee('08:22:00');
    $visits = $page->instance()->visits()->keyBy('no_rawat');
    expect($visits['2026/11/26/000005']->served_at)->toBeNull();
});

test('doctors and outpatient nurses can open the PCare monitoring menu', function (array $profile): void {
    $this->actingAs(User::factory()->create($profile));
    $this->get(route('dashboard'))->assertOk()->assertSee('Monitoring Bridging PCare');
    $this->get(route('menu.show', 'monitoring'))->assertOk()->assertSee('Monitoring Bridging PCare');
})->with([
    'doctor' => [['khanza_doctor_code' => 'D01']],
    'nurse' => [['khanza_staff_code' => 'N01', 'khanza_outpatient_access' => true]],
]);

test('PCare monitoring reads all four stages per visit and distinguishes unavailable sources', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 26)->setTime(9, 0));
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    addOutpatientVisit('000001', 'Pasien Monitoring', 'D01');
    addOutpatientVisit('000002', 'Pasien Menunggu', 'D01');
    $schema = Schema::connection('khanza');
    $db = DB::connection('khanza');
    foreach (['antrean_terkirim_bpjs', 'antrean_fktp_attendances', 'pcare_pendaftaran', 'pcare_rujuk_khusus'] as $table) {
        $schema->create($table, fn (Blueprint $table) => $table->string('no_rawat'));
        $db->table($table)->insert(['no_rawat' => '2026/11/26/000001']);
    }
    $db->table('antrean_terkirim_bpjs')->insert(['no_rawat' => '2026/11/26/000001']);

    $this->get(route('menu.show', 'monitoring'))->assertOk()->assertSee('Monitoring Bridging PCare');
    $page = Livewire::test('menu.waktu-tunggu-pcare', ['monitoring' => true])
        ->assertSeeInOrder(['Ambil Antrean', 'Panggil', 'Pendaftaran', 'Pelayanan'])
        ->assertSee('Pasien Monitoring')->assertSee('Pasien Menunggu')
        ->assertSee('Tercatat')->assertSee('Belum')->assertSee('Tidak tersedia');
    $visits = $page->instance()->visits()->keyBy('no_rawat');
    expect($visits)->toHaveCount(2)
        ->and((int) $visits['2026/11/26/000001']->pcare_served)->toBe(1)
        ->and((int) $visits['2026/11/26/000002']->pcare_registered)->toBe(0)
        ->and($visits['2026/11/26/000002']->pcare_served)->toBeNull();
});

test('the PCare visit report combines selected visit types and excludes unmatched visits', function (): void {
    $this->actingAs(User::factory()->create(['khanza_doctor_code' => 'D01']));
    $schema = Schema::connection('khanza');
    $db = DB::connection('khanza');
    $tables = ['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'];
    foreach ($tables as $index => $table) {
        $number = sprintf('%06d', $index + 1);
        addOutpatientVisit($number, 'Pasien Jenis '.$index, 'D01');
        $schema->create($table, function (Blueprint $table): void {
            $table->string('no_rawat');
            $table->string('noKunjungan');
        });
        $db->table($table)->insert(['no_rawat' => '2026/11/26/'.$number, 'noKunjungan' => 'PC-'.$number]);
    }
    addOutpatientVisit('000004', 'Pasien Tanpa PCare', 'D01');
    $schema->create('pcare_pendaftaran', function (Blueprint $table): void {
        $table->string('no_rawat')->primary();
        $table->string('noKartu');
        $table->string('kdTkp');
    });
    $db->table('pcare_pendaftaran')->insert([
        ['no_rawat' => '2026/11/26/000001', 'noKartu' => '0000000000001', 'kdTkp' => '10 Rawat Jalan'],
        ['no_rawat' => '2026/11/26/000002', 'noKartu' => '0000000000002', 'kdTkp' => '20 Rawat Inap'],
    ]);

    $this->get(route('dashboard'))->assertOk()->assertSee('Kunjungan PCare');
    $this->get(route('menu.show', 'kunjungan-pcare'))->assertOk()->assertSee('Jenis Kunjungan');

    Livewire::test('menu.waktu-tunggu-pcare', ['monitoring' => true, 'visitReport' => true])
        ->assertSee('No. Peserta')->assertSee('Jenis Perawatan')
        ->assertSee('0000000000001')->assertSee('10 Rawat Jalan')
        ->assertSee('0000000000002')->assertSee('20 Rawat Inap')
        ->assertSee('No. Kunjungan')->assertDontSee('Ambil Antrean')->assertDontSee('Pelayanan')
        ->assertSee('PC-000001')->assertSee('PC-000002')->assertSee('PC-000003')
        ->assertSee('Pasien Jenis 0')->assertSee('Pasien Jenis 1')->assertSee('Pasien Jenis 2')
        ->assertDontSee('Pasien Tanpa PCare')
        ->set('filterCareType', '20 Rawat Inap')
        ->assertSee('Pasien Jenis 1')->assertDontSee('Pasien Jenis 0')->assertDontSee('Pasien Jenis 2')
        ->set('selectedVisitTypes', [$tables[0], $tables[2], 'reg_periksa'])
        ->assertSee('Tidak ada kunjungan yang sesuai dengan filter.')
        ->set('filterCareType', '')
        ->assertSee('Pasien Jenis 0')->assertDontSee('Pasien Jenis 1')->assertSee('Pasien Jenis 2')
        ->set('selectedVisitTypes', [])
        ->assertSee('Tidak ada kunjungan yang sesuai dengan filter.');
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
