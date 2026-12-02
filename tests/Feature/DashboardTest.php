<?php

use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk()
        ->assertSee('Menu SIMRS')
        ->assertSee('Cari menu')
        ->assertDontSee('Ringkasan hari ini')
        ->assertSeeTextInOrder(['Menu', 'Registrasi', 'Igd', 'Laborat', 'Radiologi', 'Farmasi', 'Rawat Inap', 'Rawat Jalan']);
});

dataset('module pages', [
    ['registrasi.index', 'Registrasi'],
    ['igd.index', 'Igd'],
    ['laborat.index', 'Laborat'],
    ['radiologi.index', 'Radiologi'],
    ['farmasi.index', 'Farmasi'],
    ['rawat-inap.index', 'Rawat Inap'],
    ['rawat-jalan.index', 'Daftar Pasien Rawat Jalan'],
]);

test('guests are redirected to login from module pages', function (string $route, string $heading) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with('module pages');

test('the outpatient page opens its list without the retired module tabs', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('rawat-jalan.index'))
        ->assertOk()
        ->assertSee('Daftar Pasien Rawat Jalan')
        ->assertDontSee('Halaman Rawat Jalan');

    $this->get('/rawat-jalan/pemeriksaan')->assertNotFound();
    $this->get('/rawat-jalan/riwayat-kunjungan')->assertNotFound();
});

test('authenticated users can open module pages with active navigation', function (string $route, string $heading) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertOk()
        ->assertSee($heading)
        ->assertSee('href="'.route($route).'"', escape: false)
        ->assertSee('aria-current="page"', escape: false);
})->with('module pages');
