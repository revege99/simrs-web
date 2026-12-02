<?php

use App\Models\User;

test('guests reach the branded login page from the homepage', function () {
    $this->get(route('home'))->assertRedirect(route('dashboard'));

    $this->followingRedirects()
        ->get(route('home'))
        ->assertOk()
        ->assertSee('RSU Sint Lucia')
        ->assertSee('data-test="login-button"', escape: false);
});

test('authenticated users reach the SIMRS dashboard from the homepage', function () {
    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Menu SIMRS');
});
