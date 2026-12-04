<?php

use Illuminate\Foundation\Vite;

test('proxied requests load built assets and keep generated URLs on HTTPS', function () {
    config(['simrs.khanza_auth.enabled' => true, 'trustedproxy.proxies' => ['127.0.0.1'], 'trustedproxy.origin' => null]);
    $hotFile = tmpfile();
    try {
        fwrite($hotFile, 'http://[::1]:5173');
        app(Vite::class)->useHotFile(stream_get_meta_data($hotFile)['uri']);

        $this->get('http://localhost:8000/login')->assertOk()->assertSee('http://[::1]:5173/@vite/client', escape: false);

        \Livewire\trigger('flush-state');

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('http://simrs-example.ngrok-free.dev/login', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertSee('https://simrs-example.ngrok-free.dev/build/assets/', escape: false)
            ->assertSee('action="https://simrs-example.ngrok-free.dev/login"', escape: false)
            ->assertSee('src="https://simrs-example.ngrok-free.dev/flux/', escape: false)
            ->assertDontSee(':5173', escape: false);
    } finally {
        fclose($hotFile);
    }
});
