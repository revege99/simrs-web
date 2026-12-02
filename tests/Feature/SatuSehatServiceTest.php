<?php

namespace Tests\Feature;

use App\Actions\BridgeServiceRun;
use App\Actions\SatuSehatService;
use App\Actions\SatuSehatSettings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class SatuSehatServiceTest extends TestCase
{
    private BridgeServiceRun $run;

    private SatuSehatService $service;

    private const NO = '2026/11/11/000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        config(['database.connections.khanza' => config('database.connections.sqlite')]);
        DB::purge('khanza');
        app(SatuSehatSettings::class)->install();
        app(SatuSehatSettings::class)->save([
            'client_id' => 'test-client', 'client_secret' => 'test-secret', 'organization_id' => 'org-1', 'location_id' => 'loc-1',
        ], [
            'auth_url' => 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1/accesstoken',
            'fhir_url' => 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1',
        ]);
        $tables = [
            'reg_periksa' => ['no_rawat', 'tgl_registrasi', 'jam_reg', 'status_lanjut', 'stts', 'no_rkm_medis', 'kd_dokter', 'kd_poli'],
            'pasien' => ['no_rkm_medis', 'nm_pasien', 'no_ktp'], 'dokter' => ['kd_dokter', 'nm_dokter'],
            'pegawai' => ['nik', 'no_ktp'], 'poliklinik' => ['kd_poli', 'nm_poli'],
            'diagnosa_pasien' => ['no_rawat', 'kd_penyakit', 'status'], 'penyakit' => ['kd_penyakit', 'nm_penyakit'],
            'pemeriksaan_ralan' => ['no_rawat', 'tgl_perawatan', 'jam_rawat', 'nip', 'penilaian', 'rtl', 'suhu_tubuh', 'respirasi', 'nadi', 'spo2', 'gcs', 'tinggi', 'berat', 'lingkar_perut', 'tensi', 'kesadaran'],
            'prosedur_pasien' => ['no_rawat', 'kode', 'status'], 'icd9' => ['kode', 'deskripsi_panjang'],
            'resep_obat' => ['no_rawat', 'no_resep', 'kd_dokter', 'tgl_peresepan', 'jam_peresepan', 'tgl_penyerahan', 'jam_penyerahan', 'tgl_perawatan', 'jam'],
            'resep_dokter' => ['no_resep', 'kode_brng', 'jml', 'aturan_pakai'],
            'satu_sehat_mapping_obat' => ['kode_brng', 'obat_display', 'route_system', 'route_code', 'route_display', 'denominator_code', 'denominator_system'],
            'satu_sehat_medication' => ['kode_brng', 'id_medication'],
            'detail_pemberian_obat' => ['no_rawat', 'tgl_perawatan', 'jam', 'kode_brng', 'no_batch', 'no_faktur', 'kd_bangsal', 'jml'],
            'aturan_pakai' => ['no_rawat', 'tgl_perawatan', 'jam', 'kode_brng', 'aturan'],
            'satu_sehat_mapping_lokasi_depo_farmasi' => ['kd_bangsal', 'id_lokasi_satusehat'],
            'satu_sehat_encounter_new' => ['no_rawat', 'id_encounter', 'patient_id', 'status', 'response'],
        ];
        foreach ($tables as $name => $columns) {
            Schema::connection('khanza')->create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $name) {
                    $table->string($name)->nullable();
                }
            });
        }
        $data = [
            'reg_periksa' => ['no_rawat' => self::NO, 'tgl_registrasi' => '2026-11-11', 'jam_reg' => '08:00:00', 'status_lanjut' => 'Ralan', 'stts' => 'Sudah', 'no_rkm_medis' => '001', 'kd_dokter' => 'D1', 'kd_poli' => 'P1'],
            'pasien' => ['no_rkm_medis' => '001', 'nm_pasien' => 'Test Patient', 'no_ktp' => '1111111111111111'],
            'dokter' => ['kd_dokter' => 'D1', 'nm_dokter' => 'Test Doctor'], 'pegawai' => ['nik' => 'D1', 'no_ktp' => '2222222222222222'],
            'poliklinik' => ['kd_poli' => 'P1', 'nm_poli' => 'Umum'],
            'diagnosa_pasien' => ['no_rawat' => self::NO, 'kd_penyakit' => 'A01', 'status' => 'Ralan'], 'penyakit' => ['kd_penyakit' => 'A01', 'nm_penyakit' => 'Test'],
            'pemeriksaan_ralan' => ['no_rawat' => self::NO, 'tgl_perawatan' => '2026-11-11', 'jam_rawat' => '08:30:00', 'nip' => 'D1', 'penilaian' => 'Assessment', 'rtl' => 'Plan', 'suhu_tubuh' => '36,5', 'respirasi' => '20', 'nadi' => '80', 'spo2' => '98', 'gcs' => '15', 'tinggi' => '170', 'berat' => '60', 'lingkar_perut' => '80', 'tensi' => '120/80', 'kesadaran' => 'Compos Mentis'],
            'prosedur_pasien' => ['no_rawat' => self::NO, 'kode' => '89.0', 'status' => 'Ralan'], 'icd9' => ['kode' => '89.0', 'deskripsi_panjang' => 'Test procedure'],
            'resep_obat' => ['no_rawat' => self::NO, 'no_resep' => 'R1', 'kd_dokter' => 'D1', 'tgl_peresepan' => '2026-11-11', 'jam_peresepan' => '09:00:00', 'tgl_penyerahan' => '2026-11-11', 'jam_penyerahan' => '09:30:00', 'tgl_perawatan' => '2026-11-11', 'jam' => '09:30:00'],
            'resep_dokter' => ['no_resep' => 'R1', 'kode_brng' => 'B1', 'jml' => '10', 'aturan_pakai' => '3 x 1'],
            'satu_sehat_mapping_obat' => ['kode_brng' => 'B1', 'obat_display' => 'Test medication', 'route_system' => 'http://www.whocc.no/atc', 'route_code' => 'O', 'route_display' => 'Oral', 'denominator_code' => 'TAB', 'denominator_system' => 'http://terminology.kemkes.go.id'],
            'satu_sehat_medication' => ['kode_brng' => 'B1', 'id_medication' => 'med-1'],
            'detail_pemberian_obat' => ['no_rawat' => self::NO, 'tgl_perawatan' => '2026-11-11', 'jam' => '09:30:00', 'kode_brng' => 'B1', 'no_batch' => 'batch1', 'no_faktur' => 'f1', 'kd_bangsal' => 'DEP1', 'jml' => '10'],
            'aturan_pakai' => ['no_rawat' => self::NO, 'tgl_perawatan' => '2026-11-11', 'jam' => '09:30:00', 'kode_brng' => 'B1', 'aturan' => '3 x 1'],
            'satu_sehat_mapping_lokasi_depo_farmasi' => ['kd_bangsal' => 'DEP1', 'id_lokasi_satusehat' => 'location-pharmacy'],
        ];
        foreach ($data as $table => $values) {
            DB::connection('khanza')->table($table)->insert($values);
        }
        $this->run = BridgeServiceRun::start(['status' => 'running', 'started_at' => now()]);
        $this->service = app(SatuSehatService::class);
        $this->service->configure();
        Http::preventStrayRequests();
    }

    private function fake(?callable $override = null): void
    {
        Http::fake(function ($request) use ($override) {
            if ($override && ($result = $override($request)) !== null) {
                return $result;
            }
            if (parse_url($request->url(), PHP_URL_PATH) === '/oauth2/v1/accesstoken') {
                return Http::response(['access_token' => 'test-token', 'expires_in' => 3600]);
            }
            if ($request->method() === 'GET') {
                $type = basename(parse_url($request->url(), PHP_URL_PATH));

                return Http::response(['resourceType' => 'Bundle', 'entry' => $type === 'Encounter' ? [] : [['resource' => ['id' => strtolower($type).'-1']]]]);
            }

            return Http::response(['resourceType' => ($request->data()['resourceType'] ?? null), 'id' => 'id-'.substr(hash('sha256', json_encode($request->data())), 0, 16)], 201);
        });
    }

    private function scan(): void
    {
        $this->service->scan($this->run, '2026-11-11', '2026-11-11', fn () => null);
    }

    public function test_all_resources_are_sent_once_with_correct_references_and_dosage(): void
    {
        $this->fake();
        $this->scan();
        $this->assertDatabaseCount('satu_sehat_service_resources', 18, 'khanza');
        $this->assertSame(18, DB::connection('khanza')->table('satu_sehat_service_resources')->where('status', 'success')->count());
        $this->assertSame(0, (int) DB::connection('khanza')->table('service_runs')->sole()->failed);
        $this->scan();
        $posts = Http::recorded(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/fhir-r4/v1/'));
        $this->assertCount(18, $posts);
        $this->assertCount(1, Http::recorded(fn ($request) => parse_url($request->url(), PHP_URL_PATH) === '/oauth2/v1/accesstoken'));
        Http::assertSent(fn ($request) => $request->url() === 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1/accesstoken?grant_type=client_credentials'
            && $request['client_id'] === 'test-client' && $request['client_secret'] === 'test-secret');
        Http::assertSent(fn ($request) => ($request->data()['resourceType'] ?? null) === 'Encounter' && $request['period']['start'] === '2026-11-11T01:00:00+00:00');
        Http::assertSent(fn ($request) => ($request->data()['resourceType'] ?? null) === 'MedicationRequest'
            && $request['dosageInstruction'][0]['doseAndRate'][0]['doseQuantity']['value'] === 1.0
            && $request['dispenseRequest']['quantity']['value'] === 10.0);
        $this->assertStringNotContainsString('test-secret', DB::connection('khanza')->table('service_logs')->pluck('message')->implode(' '));
    }

    public function test_ambiguous_result_is_not_resent(): void
    {
        $this->fake(fn ($request) => $request->method() === 'POST' && ($request->data()['resourceType'] ?? null) === 'Encounter' ? Http::response('gateway error', 502) : null);
        $this->scan();
        $this->travel(10)->minutes();
        $this->scan();
        $this->assertDatabaseHas('satu_sehat_service_resources', ['resource_type' => 'Encounter', 'status' => 'uncertain', 'attempts' => 1], 'khanza');
        $this->assertCount(1, Http::recorded(fn ($request) => ($request->data()['resourceType'] ?? null) === 'Encounter'));
    }

    public function test_rejection_retries_after_cooldown_and_cancellation_is_excluded(): void
    {
        $this->fake(fn ($request) => ($request->data()['resourceType'] ?? null) === 'Encounter' ? Http::response(['resourceType' => 'OperationOutcome'], 400) : null);
        $this->scan();
        $this->scan();
        $this->assertDatabaseHas('satu_sehat_service_resources', ['status' => 'failed', 'attempts' => 1], 'khanza');
        $this->travel(6)->minutes();
        $this->scan();
        $this->assertDatabaseHas('satu_sehat_service_resources', ['status' => 'failed', 'attempts' => 2], 'khanza');
        DB::connection('khanza')->table('reg_periksa')->update(['stts' => 'Batal']);
        $this->travel(6)->minutes();
        $this->scan();
        $this->assertDatabaseHas('satu_sehat_service_resources', ['attempts' => 2], 'khanza');
    }

    public function test_existing_legacy_encounter_is_reused(): void
    {
        DB::connection('khanza')->table('satu_sehat_encounter_new')->insert(['no_rawat' => self::NO, 'status' => 'success', 'id_encounter' => 'old-encounter', 'patient_id' => 'patient-1']);
        $this->fake();
        $this->scan();
        Http::assertNotSent(fn ($request) => ($request->data()['resourceType'] ?? null) === 'Encounter');
        $this->assertDatabaseHas('satu_sehat_service_resources', ['resource_type' => 'Encounter', 'resource_id' => 'old-encounter', 'status' => 'success'], 'khanza');
        Http::assertSent(fn ($request) => ($request->data()['resourceType'] ?? null) === 'Condition' && $request['encounter']['reference'] === 'Encounter/old-encounter');
    }

    public function test_missing_diagnosis_does_not_block_other_resources(): void
    {
        DB::connection('khanza')->table('diagnosa_pasien')->delete();
        $this->fake();
        $this->scan();
        $this->assertDatabaseHas('satu_sehat_service_resources', ['resource_type' => 'Observation', 'status' => 'success'], 'khanza');
        $this->assertDatabaseHas('satu_sehat_service_resources', ['resource_type' => 'MedicationRequest', 'status' => 'success'], 'khanza');
    }

    public function test_timeout_and_malformed_success_require_reconciliation(): void
    {
        $this->fake(fn ($request) => ($request->data()['resourceType'] ?? null) === 'Encounter' ? Http::failedConnection() : null);
        $this->scan();
        $this->scan();
        $this->assertDatabaseHas('satu_sehat_service_resources', ['status' => 'uncertain', 'attempts' => 1], 'khanza');
        DB::connection('khanza')->table('satu_sehat_service_resources')->delete();
        $this->fake(fn ($request) => ($request->data()['resourceType'] ?? null) === 'Encounter' ? Http::response('not json', 201) : null);
        $this->scan();
        $this->assertDatabaseHas('satu_sehat_service_resources', ['status' => 'uncertain', 'resource_id' => null], 'khanza');
    }

    public function test_check_command_uses_no_bpjs_configuration_and_sends_nothing(): void
    {

        Http::fake();
        $this->artisan('service:satu-sehat', ['--check' => true])
            ->expectsOutput('Konfigurasi dan tabel kontrol tersedia. Tidak ada data yang dikirim.')
            ->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_inpatient_uses_inpatient_examination_and_categories(): void
    {
        $exam = (array) DB::connection('khanza')->table('pemeriksaan_ralan')->first();
        Schema::connection('khanza')->create('pemeriksaan_ranap', function (Blueprint $table) use ($exam) {
            foreach (array_keys($exam) as $column) {
                $table->string($column)->nullable();
            }
        });
        $exam['jam_rawat'] = '08:45:00';
        DB::connection('khanza')->table('pemeriksaan_ranap')->insert($exam);
        DB::connection('khanza')->table('reg_periksa')->update(['status_lanjut' => 'Ranap']);
        foreach (['diagnosa_pasien', 'prosedur_pasien'] as $table) {
            DB::connection('khanza')->table($table)->update(['status' => 'Ranap']);
        }
        $this->fake();
        $this->scan();
        Http::assertSent(fn ($request) => ($request->data()['resourceType'] ?? null) === 'Encounter' && $request['class']['code'] === 'IMP');
        Http::assertSent(fn ($request) => ($request->data()['resourceType'] ?? null) === 'Observation' && $request['effectiveDateTime'] === '2026-11-11T01:45:00+00:00');
        Http::assertSent(fn ($request) => ($request->data()['resourceType'] ?? null) === 'MedicationRequest' && $request['category'][0]['coding'][0]['code'] === 'inpatient');
        $this->assertSame(0, (int) DB::connection('khanza')->table('service_runs')->sole()->failed);
    }

    public function test_default_scan_includes_yesterday_across_month_boundary_in_jakarta(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-01 00:15:00', 'Asia/Jakarta'));

        $this->mock(SatuSehatService::class, function ($mock) {
            $mock->shouldReceive('configure')->once()->withNoArgs();
            $mock->shouldReceive('scan')->once()->withArgs(function ($run, $from, $to, $output) {
                $this->assertSame('2026-10-31', $from);
                $this->assertSame('2026-11-01', $to);

                return true;
            });
        });
        $this->artisan('service:satu-sehat', ['--once' => true])->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_terminal_names_observations_and_all_items_follow_resource_order(): void
    {
        foreach (['resep_dokter', 'satu_sehat_mapping_obat', 'satu_sehat_medication', 'detail_pemberian_obat', 'aturan_pakai'] as $table) {
            $item = (array) DB::connection('khanza')->table($table)->first();
            $item['kode_brng'] = 'B2';
            DB::connection('khanza')->table($table)->insert($item);
        }
        $messages = [];
        $output = function ($level, $message) use (&$messages) {
            $messages[] = $message;
        };
        $this->fake();
        $this->service->scan($this->run, '2026-11-11', '2026-11-11', $output);
        $text = implode("\n", $messages);
        $this->assertStringContainsString('Observation Tinggi Badan | BERHASIL TERKIRIM', $text);
        $this->assertStringContainsString('Nama     : Test Patient', $text);
        $this->assertSame(1, substr_count($text, self::NO));
        $this->assertStringNotContainsString('03 Observation', $text);
        $this->assertStringContainsString(str_repeat('-', 72), $text);
        $this->assertStringContainsString('Observation Suhu | DATA TERKIRIM: 36.5 Cel', $text);
        $ranks = ['Encounter' => 1, 'Condition' => 2, 'Observation' => 3, 'Procedure' => 4,
            'ClinicalImpression' => 5, 'MedicationRequest' => 6, 'MedicationDispense' => 7, 'MedicationStatement' => 8, 'CarePlan' => 9];
        $order = Http::recorded(fn ($request) => str_contains($request->url(), '/fhir-r4/v1/') && $request->method() === 'POST')
            ->map(fn ($pair) => $ranks[$pair[0]['resourceType']])->values()->all();
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);
        $this->assertSame(2, count(array_filter($order, fn ($rank) => $rank === 6)));
        $messages = [];
        $this->service->scan($this->run, '2026-11-11', '2026-11-11', $output);
        $text = implode("\n", $messages);
        $this->assertStringContainsString('Observation Suhu | SUDAH TERKIRIM | ID:', $text);
        $this->assertStringNotContainsString('| MENGIRIM', $text);
    }

    public function test_native_khanza_encounter_and_condition_are_reconciled_without_posting_them_again(): void
    {
        Schema::connection('khanza')->create('satu_sehat_encounter', function (Blueprint $table): void {
            $table->string('no_rawat')->primary();
            $table->string('id_encounter');
        });
        Schema::connection('khanza')->create('satu_sehat_condition', function (Blueprint $table): void {
            foreach (['no_rawat', 'kd_penyakit', 'status', 'id_condition'] as $column) {
                $table->string($column);
            }
        });
        DB::connection('khanza')->table('satu_sehat_encounter')->insert(['no_rawat' => self::NO, 'id_encounter' => 'native-encounter']);
        DB::connection('khanza')->table('satu_sehat_condition')->insert([
            'no_rawat' => self::NO, 'kd_penyakit' => 'A01', 'status' => 'Ralan', 'id_condition' => 'native-condition',
        ]);
        $this->fake(fn ($request) => str_ends_with($request->url(), '/Encounter/native-encounter')
            ? Http::response(['resourceType' => 'Encounter', 'id' => 'native-encounter', 'subject' => ['reference' => 'Patient/patient-1']])
            : null);
        $this->scan();

        Http::assertNotSent(fn ($request) => $request->method() === 'POST'
            && in_array($request['resourceType'] ?? null, ['Encounter', 'Condition'], true));
        $this->assertDatabaseHas('satu_sehat_service_resources', ['resource_type' => 'Encounter', 'resource_id' => 'native-encounter'], 'khanza');
        $this->assertDatabaseHas('satu_sehat_service_resources', ['resource_type' => 'Condition', 'resource_id' => 'native-condition'], 'khanza');
    }

    public function test_configuration_page_keeps_secret_out_of_the_rendered_form_and_rejects_mixed_environments(): void
    {
        $url = route('menu.show', 'konfigurasi-satusehat');
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->make())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->make(['khanza_admin' => true]))->get($url)
            ->assertOk()->assertSee('Konfigurasi SATUSEHAT')->assertDontSee('test-secret');

        Livewire::test('menu.satu-sehat-settings')->set('locationId', 'loc-new')
            ->set('authUrl', 'https://api-satusehat.kemkes.go.id/oauth2/v1/accesstoken')
            ->call('save', 'replacement-secret')->assertHasErrors('authUrl')
            ->set('fhirUrl', 'https://api-satusehat.kemkes.go.id/fhir-r4/v1')
            ->call('save', '')->assertHasNoErrors();
        $this->assertDatabaseHas('ss_config', ['location_id' => 'loc-new', 'client_secret' => 'test-secret'], 'khanza');
    }
}
