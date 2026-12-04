<x-layouts::auth.login title="Masuk ke SIMRS" :facility-name="$facilityName">
    @php($khanzaLogin = config('simrs.khanza_auth.enabled'))
    @php($inputClass = 'h-11! rounded-xl! border-slate-300! bg-white! text-slate-800! placeholder:text-slate-600! focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700')

    <div class="space-y-4">
        <div class="space-y-1.5 text-center">
            <h1 id="login-heading" class="text-2xl font-bold tracking-tight text-[#11254d]">Masuk ke SIMRS</h1>
            <p class="text-sm leading-relaxed text-slate-600">Selamat datang di Sistem Informasi Manajemen FKTP {{ $facilityName }}.</p>
        </div>

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('login.store') }}" class="space-y-3.5">
            @csrf

            <flux:input
                :name="$khanzaLogin ? 'username' : 'email'"
                :aria-label="$khanzaLogin ? 'Username' : (app()->isLocal() ? 'Email atau username' : 'Email')"
                :placeholder="$khanzaLogin ? 'Username' : (app()->isLocal() ? 'Email atau username' : 'Email')"
                icon="user"
                :value="old($khanzaLogin ? 'username' : 'email')"
                :type="$khanzaLogin || app()->isLocal() ? 'text' : 'email'"
                :class:input="$inputClass"
                required
                autofocus
                autocomplete="username"
            />

            <flux:input
                name="password"
                aria-label="Kata Sandi"
                placeholder="Kata Sandi"
                icon="lock-closed"
                type="password"
                :class:input="$inputClass"
                class="[&_button]:cursor-pointer [&_button]:focus-visible:outline-2 [&_button]:focus-visible:outline-teal-700"
                required
                autocomplete="current-password"
                viewable
            />

            <div class="flex flex-wrap items-center justify-between gap-2 py-1">
                <flux:checkbox name="remember" label="Ingat saya" :checked="old('remember')" class="cursor-pointer" />
                @if (Route::has('password.request'))
                    <flux:link class="rounded-sm text-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700" :href="route('password.request')" wire:navigate>
                        Lupa kata sandi?
                    </flux:link>
                @endif
            </div>

            <flux:button variant="primary" type="submit" icon="arrow-right-end-on-rectangle"
                class="h-11! w-full cursor-pointer rounded-xl! bg-teal-700! font-semibold! text-white! hover:bg-teal-800! focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700" data-test="login-button">
                Masuk
            </flux:button>
        </form>

        @if (! $khanzaLogin)
            @push('login-assets')
                @vite('resources/js/passkeys.js')
            @endpush
            <x-passkey-verify :label="__('Masuk dengan passkey')" separator="atau" :separator-first="true" :load-assets="false" />
        @endif

        @if (Route::has('register') && ! $khanzaLogin)
            <p class="text-center text-sm text-workspace-secondary">
                Belum punya akun?
                <flux:link :href="route('register')" wire:navigate>Daftar</flux:link>
            </p>
        @endif
    </div>
</x-layouts::auth.login>
