<?php

use App\Http\Middleware\EnsureKhanzaIdentity;
use App\Livewire\Settings\Appearance;
use App\Livewire\Settings\Profile;
use App\Livewire\Settings\Security;
use Illuminate\Support\Facades\Route;

if (config('simrs.khanza_auth.enabled')) {
    Route::middleware(['auth', EnsureKhanzaIdentity::class, 'verified'])->group(function () {
        Route::redirect('settings', 'settings/appearance');
        Route::livewire('settings/appearance', Appearance::class)->name('appearance.edit');
    });

    return;
}

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', Profile::class)->name('profile.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('settings/appearance', Appearance::class)->name('appearance.edit');

    Route::livewire('settings/security', Security::class)
        ->middleware([
            'password.confirm',
        ])
        ->name('security.edit');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
