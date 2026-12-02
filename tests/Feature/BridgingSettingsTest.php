<?php

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('only Khanza admins can open and save bridging settings', function () {
    $this->actingAs(User::factory()->create())->get(route('menu.show', 'base-url-bridging'))->assertForbidden();
    Livewire::test('menu.bridging-settings', ['menu' => 'kredensial-bridging'])->assertForbidden();

    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $this->get(route('menu.show', 'base-url-bridging'))->assertOk()->assertSee('Base URL PCare');
    $this->get(route('menu.show', 'kredensial-bridging'))->assertOk()->assertSee('Konfigurasi BPJS');
});

test('bridging settings are encrypted and blank credential fields preserve saved values', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Livewire::test('menu.bridging-settings', ['menu' => 'base-url-bridging'])
        ->set('settings.pcare_url', 'https://example.test/pcare?secret=example')
        ->call('save')->assertHasErrors('settings.pcare_url')
        ->set('settings.pcare_url', 'https://example.test/pcare/')
        ->call('save')->assertHasNoErrors();

    $url = DB::table('bridging_settings')->where('name', 'pcare_url')->value('encrypted_value');
    expect(Crypt::decryptString($url))->toBe('https://example.test/pcare');

    Livewire::test('menu.bridging-settings', ['menu' => 'kredensial-bridging'])
        ->call('selectCredentials')
        ->call('editCredentials')
        ->set('settings.consumer_id', base64_encode('encrypted-test-id'))
        ->call('save')->assertHasErrors('settings.consumer_id')
        ->set('settings.consumer_id', '')
        ->set('settings.secret_key', 'fixture-secret')
        ->call('save')->assertHasNoErrors()->assertSet('editingCredentials', false)
        ->call('editCredentials')
        ->set('settings.secret_key', '')
        ->set('settings.application_code', '001')
        ->call('save')->assertHasNoErrors();

    $stored = DB::table('bridging_settings')->where('name', 'secret_key')->value('encrypted_value');
    expect($stored)->not->toBe('fixture-secret')
        ->and(Crypt::decryptString($stored))->toBe('fixture-secret');
    $this->assertDatabaseCount('bridging_settings', 3);
});

test('one credentials row reveals the configuration and only edit mode accepts changes', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    foreach (['consumer_id' => '12345', 'password' => 'fixture-old-password'] as $field => $value) {
        DB::table('bridging_settings')->insert([
            'name' => $field, 'encrypted_value' => Crypt::encryptString($value), 'updated_at' => now(),
        ]);
    }

    Livewire::test('menu.bridging-settings', ['menu' => 'kredensial-bridging'])
        ->assertSee('Terakhir Diperbarui')
        ->assertDontSee('fixture-old-password')
        ->call('selectCredentials')
        ->assertDispatched('bridging-credentials-selected')
        ->assertSet('settings.password', 'fixture-old-password')
        ->assertSet('settings.consumer_id', '12345')
        ->assertSet('editingCredentials', false)
        ->call('editCredentials')
        ->set('settings.password', 'fixture-new-password')
        ->call('save')->assertHasNoErrors()->assertSet('editingCredentials', false)
        ->assertSet('settings.password', 'fixture-new-password')
        ->call('closeCredentials')->assertSet('settings', []);

    $stored = DB::table('bridging_settings')->where('name', 'password')->value('encrypted_value');
    expect(Crypt::decryptString($stored))->toBe('fixture-new-password');
});
