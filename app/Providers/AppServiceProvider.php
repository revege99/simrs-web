<?php

namespace App\Providers;

use App\Actions\KhanzaMenu;
use App\Http\BrowserVite;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(KhanzaMenu::class);
        $this->app->singleton(Vite::class, BrowserVite::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        app('livewire')->useScriptTagAttributes(['defer' => true]);

        Gate::define('manage-khanza-registration', fn (User $user): bool => $user->hasVerifiedEmail()
            && (in_array($user->id, config('simrs.registration_operator_ids'), true)
                || (config('simrs.khanza_auth.enabled') && $user->khanza_admin)
                || (! config('simrs.khanza_auth.enabled') && app()->isLocal() && $user->email === config('simrs.demo_login_email'))));

        Gate::define('view-khanza-cppt', fn (User $user): bool => $user->hasVerifiedEmail()
            && ($user->khanza_admin || $user->khanza_doctor_code !== null
                || ($user->khanza_staff_code !== null && $user->khanza_outpatient_access)));

        Gate::define('write-khanza-cppt', fn (User $user): bool => $user->can('view-khanza-cppt')
            && ! $user->khanza_admin && $user->khanza_staff_code !== null);

        Gate::define('create-delete-khanza-patients', fn (User $user): bool => $user->can('manage-khanza-registration')
            || $user->can('view-khanza-cppt'));

        Gate::define('edit-khanza-patients', fn (User $user): bool => $user->can('manage-khanza-registration')
            || ($user->hasVerifiedEmail() && $user->khanza_doctor_code !== null));

        Gate::define('merge-khanza-patients', function (User $user): bool {
            if (! $user->hasVerifiedEmail()) {
                return false;
            }
            if ($user->khanza_admin) {
                return true;
            }

            $username = $user->khanza_staff_code ?? $user->khanza_doctor_code;
            $key = config('simrs.khanza_auth.identifier_key');
            if ($user->khanza_identity === null || ! filled($username) || ! filled($key)) {
                return false;
            }

            try {
                return DB::connection('khanza')->table('user')
                    ->whereRaw('id_user = AES_ENCRYPT(?, ?)', [$username, $key])->where('gabung_rm', 'true')->exists();
            } catch (QueryException) {
                return false;
            }
        });

        Gate::define('view-khanza-outpatient-billing', function (User $user): bool {
            if (! $user->hasVerifiedEmail()) {
                return false;
            }
            if ($user->khanza_admin) {
                return true;
            }

            $username = $user->khanza_staff_code ?? $user->khanza_doctor_code;
            $key = config('simrs.khanza_auth.identifier_key');
            if ($user->khanza_identity === null || ! filled($username) || ! filled($key)) {
                return false;
            }

            try {
                return DB::connection('khanza')->table('user')
                    ->whereRaw('id_user = AES_ENCRYPT(?, ?)', [$username, $key])->where('billing_ralan', 'true')->exists();
            } catch (QueryException) {
                return false;
            }
        });

        Gate::define('view-khanza-pharmacy', function (User $user, string $section): bool {
            $permission = match ($section) {
                'daftar' => 'resep_dokter',
                'nomor' => 'resep_obat',
                'validasi', 'posting' => 'beri_obat',
                default => null,
            };

            if ($permission === null || ! $user->hasVerifiedEmail()) {
                return false;
            }

            if ($user->khanza_admin) {
                return true;
            }

            $username = $user->khanza_staff_code ?? $user->khanza_doctor_code;
            $key = config('simrs.khanza_auth.identifier_key');
            if ($user->khanza_identity === null || ! filled($username) || ! filled($key)) {
                return false;
            }

            try {
                return DB::connection('khanza')->table('user')
                    ->whereRaw('id_user = AES_ENCRYPT(?, ?)', [$username, $key])
                    ->where($permission, 'true')
                    ->when(in_array($section, ['validasi', 'posting'], true), fn ($query) => $query->where('resep_dokter', 'true'))
                    ->when($section === 'posting', fn ($query) => $query->where('obat', 'true'))
                    ->exists();
            } catch (QueryException) {
                return false;
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
