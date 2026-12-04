<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config([
        'simrs.khanza_auth' => [
            'enabled' => true,
            'identifier_key' => 'fixture-identifier',
            'password_key' => 'fixture-password',
        ],
        'fortify.username' => 'username',
        'fortify.lowercase_usernames' => false,
    ]);

    $connection = DB::connection('khanza');
    $connection->getPdo()->sqliteCreateFunction('AES_ENCRYPT', fn (string $value, string $key): string => hash_hmac('sha256', $value, $key), 2);

    $schema = Schema::connection('khanza');
    $schema->create('admin', function (Blueprint $table): void {
        $table->string('usere');
        $table->string('passworde');
    });
    $schema->create('user', function (Blueprint $table): void {
        $table->string('id_user');
        $table->string('password');
        $table->string('tindakan_ralan')->default('true');
    });
    $schema->create('dokter', function (Blueprint $table): void {
        $table->string('kd_dokter');
        $table->string('nm_dokter');
    });
    $schema->create('pegawai', function (Blueprint $table): void {
        $table->string('nik');
        $table->string('nama');
    });
});

afterEach(function () {
    DB::purge('khanza');
});

test('the login page uses the facility name in Khanza and the supplied FKTP branding', function () {
    Schema::connection('khanza')->create('setting', function (Blueprint $table): void {
        $table->string('nama_instansi');
    });
    DB::connection('khanza')->table('setting')->insert(['nama_instansi' => 'Klinik Uji']);

    $this->get(route('login'))->assertOk()
        ->assertSee('Masuk ke SIMRS - Klinik Uji')
        ->assertSee('Sistem Informasi Manajemen FKTP Klinik Uji')
        ->assertSee('logosimrs-web.png')
        ->assertDontSee('RSU Sint Lucia');
});

test('Fortify signs in a Khanza doctor and creates one local session identity', function () {
    $connection = DB::connection('khanza');
    $connection->table('user')->insert([
        'id_user' => hash_hmac('sha256', 'DOK-01', 'fixture-identifier'),
        'password' => hash_hmac('sha256', 'doctor-password', 'fixture-password'),
    ]);
    $connection->table('dokter')->insert(['kd_dokter' => 'DOK-01', 'nm_dokter' => 'Dokter Uji']);
    $connection->table('pegawai')->insert(['nik' => 'DOK-01', 'nama' => 'Dokter Uji']);

    $this->post(route('login.store'), ['username' => 'DOK-01', 'password' => 'doctor-password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Dokter Uji')
        ->and($user->khanza_doctor_code)->toBe('DOK-01')
        ->and($user->khanza_staff_code)->toBe('DOK-01')
        ->and($user->khanza_outpatient_access)->toBeTrue()
        ->and($user->khanza_admin)->toBeFalse()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('doctor-password', $user->password))->toBeFalse();
    $this->get(route('dashboard'))->assertOk();

    $this->post(route('logout'));
    $this->post(route('login.store'), ['username' => 'DOK-01', 'password' => 'doctor-password'])
        ->assertSessionHasNoErrors();
    $this->assertDatabaseCount('users', 1);
});

test('Fortify prioritizes the matching Khanza admin and leaves the doctor scope empty', function () {
    $connection = DB::connection('khanza');
    $connection->table('admin')->insert([
        'usere' => hash_hmac('sha256', 'operator', 'fixture-identifier'),
        'passworde' => hash_hmac('sha256', 'admin-password', 'fixture-password'),
    ]);
    $connection->table('dokter')->insert(['kd_dokter' => 'operator', 'nm_dokter' => 'Dokter Uji']);

    $this->post(route('login.store'), ['username' => 'operator', 'password' => 'admin-password'])
        ->assertSessionHasNoErrors();

    $user = User::query()->sole();
    expect($user->khanza_admin)->toBeTrue()
        ->and($user->khanza_doctor_code)->toBeNull()
        ->and($user->can('manage-khanza-registration'))->toBeTrue();
});

test('a mismatched Khanza password or an old local account cannot sign in', function () {
    $local = User::factory()->create();
    DB::connection('khanza')->table('user')->insert([
        'id_user' => hash_hmac('sha256', 'DOK-01', 'fixture-identifier'),
        'password' => hash_hmac('sha256', 'doctor-password', 'fixture-password'),
    ]);

    $this->post(route('login.store'), ['username' => 'DOK-01', 'password' => 'wrong'])
        ->assertSessionHasErrors('username');
    $this->post(route('login.store'), ['username' => $local->email, 'password' => 'password'])
        ->assertSessionHasErrors('username');

    $this->assertGuest();
    $this->actingAs($local)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});
