<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['simrs.khanza_auth.identifier_key' => 'id-key', 'simrs.khanza_auth.password_key' => 'password-key']);
    $db = DB::connection('khanza');
    $db->getPdo()->sqliteCreateFunction('AES_ENCRYPT', fn (string $value, string $key): string => $key.':'.$value, 2);
    $db->getPdo()->sqliteCreateFunction('AES_DECRYPT', fn (?string $value, string $key): ?string => str_starts_with($value ?? '', $key.':') ? substr($value, strlen($key) + 1) : null, 2);
    $schema = Schema::connection('khanza');
    $schema->create('admin', function (Blueprint $table): void {
        $table->string('usere')->nullable();
        $table->string('passworde')->nullable();
    });
    $schema->create('user', function (Blueprint $table): void {
        $table->string('id_user')->primary();
        $table->string('password');
        $table->enum('tindakan_ralan', ['true', 'false']);
        $table->enum('stok_opname_obat', ['true', 'false'])->nullable();
    });
    foreach (['pegawai' => ['nik', 'nama'], 'dokter' => ['kd_dokter', 'nm_dokter'], 'petugas' => ['nip', 'nama']] as $table => [$id, $name]) {
        $schema->create($table, function (Blueprint $table) use ($id, $name): void {
            $table->string($id)->primary();
            $table->string($name);
        });
    }
    $db->table('dokter')->insert(['kd_dokter' => 'D01', 'nm_dokter' => 'Dokter Uji']);
    $db->table('pegawai')->insert(['nik' => 'P01', 'nama' => 'Petugas Uji']);
});

afterEach(function (): void {
    DB::purge('khanza');
});

test('only a Khanza administrator can open account maintenance', function (): void {
    $this->get(route('menu.show', 'set-admin'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('menu.show', 'set-admin'))->assertForbidden();
    Livewire::test('menu.accounts')->assertForbidden();

    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $this->get(route('menu.show', 'user'))->assertOk()->assertSee('ID Dokter/Petugas');
    $this->get(route('menu.show', 'set-admin'))->assertOk()->assertSee('ID Admin');
});

test('user creation, editing and deletion use Khanza credentials and preserve existing permissions', function (): void {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $page = Livewire::test('menu.accounts')->set('identifier', 'D01')->assertSee('Dokter Uji')
        ->call('saveAccount', 'initial-pass')->assertDontSee('initial-pass');
    $this->assertDatabaseHas('user', ['id_user' => 'id-key:D01', 'password' => 'password-key:initial-pass', 'tindakan_ralan' => 'false'], 'khanza');

    DB::connection('khanza')->table('user')->update(['stok_opname_obat' => 'true']);
    $page->call('selectAccount', 'D01')->assertSet('identifier', 'D01')->assertSee('stok_opname_obat')
        ->assertDispatched('account-password-fill', password: 'initial-pass')
        ->assertDontSee('>Baru<', escape: false)
        ->call('selectAccount', 'D01')->assertSet('identifier', '')->assertDispatched('account-password-clear')
        ->call('selectAccount', 'D01')
        ->set('identifier', 'P01')->call('confirmAccount', 'update')->assertSee('Ya, ubah')
        ->call('applyAccount', '');
    $this->assertDatabaseHas('user', ['id_user' => 'id-key:P01', 'password' => 'password-key:initial-pass', 'stok_opname_obat' => 'true'], 'khanza');

    $page->call('selectAccount', 'P01')->call('confirmAccount', 'delete')->assertSee('Ya, hapus');
    $this->assertDatabaseCount('user', 1, 'khanza');
    $page->call('applyAccount', '');
    $this->assertDatabaseCount('user', 0, 'khanza');
});

test('admin credentials can be added, changed and deleted without exposing passwords or deleting the active admin', function (): void {
    config(['simrs.khanza_auth.enabled' => true]);
    DB::connection('khanza')->table('admin')->insert(['usere' => 'id-key:manager', 'passworde' => 'password-key:existing-pass']);
    $this->actingAs(User::factory()->create(['khanza_admin' => true, 'khanza_identity' => hash('sha256', "admin\0manager")]));
    $page = Livewire::test('menu.accounts', ['admin' => true])->assertDontSee('existing-pass')
        ->call('selectAccount', 'manager')
        ->assertDispatched('account-password-fill', password: 'existing-pass')
        ->call('clearAccount')
        ->set('identifier', 'backup')->call('saveAccount', 'new-pass')
        ->call('selectAccount', 'backup')->call('confirmAccount', 'update')
        ->assertSee('x-on:click="$wire.applyAccount($refs.accountPassword.value)"', escape: false)
        ->call('applyAccount', 'changed-pass');
    $this->assertDatabaseHas('admin', ['usere' => 'id-key:backup', 'passworde' => 'password-key:changed-pass'], 'khanza');

    $page->call('selectAccount', 'manager')->call('confirmAccount', 'delete')->call('applyAccount', '');
    $this->assertDatabaseHas('admin', ['usere' => 'id-key:manager'], 'khanza');
    $page->call('selectAccount', 'backup')->call('confirmAccount', 'delete')->call('applyAccount', '');
    $this->assertDatabaseMissing('admin', ['usere' => 'id-key:backup'], 'khanza');
    $this->actingAs(User::factory()->create(['khanza_admin' => true, 'khanza_identity' => hash('sha256', "admin\0backup")]));
    Livewire::test('menu.accounts', ['admin' => true])->assertForbidden();
});

test('an active admin can change their own ID and sign in with the new ID', function (): void {
    config(['simrs.khanza_auth.enabled' => true, 'fortify.username' => 'username', 'fortify.lowercase_usernames' => false]);
    DB::connection('khanza')->table('admin')->insert(['usere' => 'id-key:manager', 'passworde' => 'password-key:existing-pass']);
    $this->actingAs(User::factory()->create(['khanza_admin' => true, 'khanza_identity' => hash('sha256', "admin\0manager")]));

    Livewire::test('menu.accounts', ['admin' => true])
        ->call('selectAccount', 'manager')
        ->set('identifier', 'new-manager')
        ->call('confirmAccount', 'update')
        ->call('applyAccount', '')
        ->assertRedirect(route('login'));

    $this->assertGuest();
    $this->assertDatabaseMissing('admin', ['usere' => 'id-key:manager'], 'khanza');
    $this->post(route('login.store'), ['username' => 'new-manager', 'password' => 'existing-pass'])
        ->assertRedirect(route('dashboard'));
    $this->assertAuthenticated();
    expect(auth()->user()->khanza_admin)->toBeTrue();
});
