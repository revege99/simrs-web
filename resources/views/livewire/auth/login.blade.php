<x-layouts::auth.login title="Masuk ke SIMRS">
    @php($khanzaLogin = config('simrs.khanza_auth.enabled'))
    @php($inputClass = 'border-workspace-line! bg-white! text-workspace-heading focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700')

    <div class="space-y-4">
        <h1 id="login-heading" class="text-lg font-bold tracking-tight text-workspace-heading">Masuk ke SIMRS</h1>

        <x-auth-session-status class="text-center" :status="session('status')" />

        @if (! $khanzaLogin)
            <x-passkey-verify />
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="space-y-3.5">
            @csrf

            <flux:input
                :name="$khanzaLogin ? 'username' : 'email'"
                :label="$khanzaLogin ? 'Username' : (app()->isLocal() ? 'Email atau username' : 'Email')"
                :value="old($khanzaLogin ? 'username' : 'email')"
                :type="$khanzaLogin || app()->isLocal() ? 'text' : 'email'"
                :class:input="$inputClass"
                required
                autofocus
                autocomplete="username"
            />

            <div class="space-y-1.5">
                <flux:input
                    name="password"
                    label="Kata Sandi"
                    type="password"
                    :class:input="$inputClass"
                    class="[&_button]:cursor-pointer [&_button]:focus-visible:outline-2 [&_button]:focus-visible:outline-teal-700"
                    required
                    autocomplete="current-password"
                    viewable
                />

                @if (Route::has('password.request'))
                    <div class="text-end">
                        <flux:link class="rounded-sm text-xs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700" :href="route('password.request')" wire:navigate>
                            Lupa kata sandi?
                        </flux:link>
                    </div>
                @endif
            </div>

            <flux:checkbox name="remember" label="Ingat saya" :checked="old('remember')" class="cursor-pointer" />

            <flux:button variant="primary" type="submit" class="w-full cursor-pointer font-semibold! focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700" data-test="login-button">
                Masuk
            </flux:button>
        </form>

        @if (Route::has('register') && ! $khanzaLogin)
            <p class="text-center text-sm text-workspace-secondary">
                Belum punya akun?
                <flux:link :href="route('register')" wire:navigate>Daftar</flux:link>
            </p>
        @endif
    </div>
</x-layouts::auth.login>