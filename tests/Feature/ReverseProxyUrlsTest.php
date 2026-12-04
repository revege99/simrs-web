<?php

use App\Models\User;

test('a trusted reverse proxy preserves HTTPS and the Apache mount for authentication and assets', function () {
    config(['trustedproxy.proxies' => ['10.147.19.106'], 'trustedproxy.origin' => 'https://sudo-su.space']);
    $mount = '/simrs-web/public';
    $upstream = 'http://10.147.19.189'.$mount;
    $external = 'https://sudo-su.space'.$mount;
    $this->withServerVariables([
        'REMOTE_ADDR' => '10.147.19.106',
        'SCRIPT_NAME' => $mount.'/index.php',
        'SCRIPT_FILENAME' => public_path('index.php'),
    ])->withHeaders([
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'sudo-su.space',
        'X-Forwarded-For' => '192.0.2.10',
        'X-Forwarded-Port' => '8443',
    ]);

    $this->get($upstream.'/?proxy-test=1')->assertRedirect($external.'/dashboard');
    $this->get($upstream.'/dashboard')->assertRedirect($external.'/login');
    $login = $this->get($upstream.'/login')->assertOk()
        ->assertSee('action="'.$external.'/login"', escape: false)
        ->assertSee($external.'/build/assets/', escape: false)
        ->assertSee('src="'.$external.'/flux/', escape: false)
        ->assertSee('data-update-uri="'.$external.'/livewire-', escape: false)
        ->assertSee('src="'.$external.'/livewire-', escape: false)
        ->assertDontSee(':5173', escape: false);

    foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $cookieName) {
        $cookie = $login->getCookie($cookieName, decrypt: false);
        expect($cookie?->isSecure())->toBeTrue()
            ->and($cookie?->getDomain())->toBeNull()
            ->and($cookie?->getSameSite())->toBe('lax');
    }

    $user = User::factory()->create();
    $this->post($upstream.'/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasNoErrors()->assertRedirect($external.'/dashboard');
    $dashboard = $this->get($upstream.'/dashboard')->assertOk()->assertSee($external.'/registrasi', escape: false);
    preg_match('/wire:snapshot=(["\'])(.*?)\1/s', $dashboard->getContent(), $snapshot);
    expect($snapshot[2] ?? null)->not->toBeNull();
    $this->postJson($upstream.app('livewire')->getUpdateUri(), ['components' => [[
        'snapshot' => html_entity_decode($snapshot[2], ENT_QUOTES, 'UTF-8'), 'updates' => [], 'calls' => [],
    ]]], ['X-Livewire' => 'true'])->assertOk();
    $this->post($upstream.'/logout')->assertRedirect($external);
    $this->assertGuest();
});

test('direct access keeps HTTP even when an untrusted client supplies forwarded headers', function (string $host, string $peer) {
    config(['trustedproxy.proxies' => ['10.147.19.106'], 'trustedproxy.origin' => 'https://sudo-su.space']);
    $mount = '/simrs-web/public';
    $origin = 'http://'.$host.$mount;
    $this->withServerVariables([
        'REMOTE_ADDR' => $peer,
        'SCRIPT_NAME' => $mount.'/index.php',
        'SCRIPT_FILENAME' => public_path('index.php'),
    ])->withHeaders([
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Host' => 'spoof.example',
        'X-Forwarded-For' => '192.0.2.10',
        'X-Forwarded-Port' => '443',
    ]);

    $this->get($origin.'/dashboard')->assertRedirect($origin.'/login');
    $login = $this->get($origin.'/login')->assertOk()
        ->assertSee('action="'.$origin.'/login"', escape: false)
        ->assertSee('data-update-uri="'.$origin.'/livewire-', escape: false)
        ->assertDontSee('spoof.example');
    expect($login->getCookie(config('session.cookie'), decrypt: false)?->isSecure())->toBeFalse();
})->with([
    'localhost' => ['localhost', '127.0.0.1'],
    'ZeroTier client' => ['10.147.19.189', '10.147.19.250'],
]);

test('the trusted edge cannot relay a different public scheme or host', function (array $headers) {
    config(['trustedproxy.proxies' => ['10.147.19.106'], 'trustedproxy.origin' => 'https://sudo-su.space']);

    $this->withServerVariables(['REMOTE_ADDR' => '10.147.19.106'])
        ->get('http://sudo-su.space/dashboard', $headers)
        ->assertBadRequest()->assertHeaderMissing('Location');
})->with([
    'an appended forged scheme' => [['X-Forwarded-Proto' => 'http, https', 'X-Forwarded-Host' => 'sudo-su.space']],
    'an appended forged host' => [['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'spoof.example, sudo-su.space']],
    'a missing forwarded scheme' => [['X-Forwarded-Host' => 'sudo-su.space']],
]);
