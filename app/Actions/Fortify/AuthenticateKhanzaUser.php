<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

class AuthenticateKhanzaUser
{
    public function __invoke(Request $request): ?User
    {
        $username = $request->string(Fortify::username())->toString();
        $password = $request->string('password')->toString();
        $identifierKey = config('simrs.khanza_auth.identifier_key');
        $passwordKey = config('simrs.khanza_auth.password_key');

        if (strlen($username) > 255 || strlen($password) > 1024) {
            return null;
        }

        if (! filled($identifierKey) || ! filled($passwordKey)) {
            throw $this->unavailable();
        }

        try {
            $khanza = DB::connection('khanza');
            $isAdmin = $khanza->table('admin')
                ->whereRaw('usere = AES_ENCRYPT(?, ?)', [$username, $identifierKey])
                ->whereRaw('passworde = AES_ENCRYPT(?, ?)', [$password, $passwordKey])
                ->exists();

            $account = $isAdmin ? null : $khanza->table('user')
                ->whereRaw('id_user = AES_ENCRYPT(?, ?)', [$username, $identifierKey])
                ->whereRaw('password = AES_ENCRYPT(?, ?)', [$password, $passwordKey])
                ->first(['tindakan_ralan']);

            if (! $isAdmin && $account === null) {
                return null;
            }

            $doctor = $isAdmin ? null : $khanza->table('dokter')
                ->where('kd_dokter', $username)->first(['kd_dokter', 'nm_dokter']);
            $staff = $isAdmin ? null : $khanza->table('pegawai')
                ->where('nik', $username)->first(['nik', 'nama']);
            $name = $isAdmin ? 'Admin Khanza' : ($staff->nama ?? $doctor->nm_dokter ?? $username);
        } catch (QueryException) {
            throw $this->unavailable();
        }

        $identity = hash('sha256', ($isAdmin ? 'admin' : 'user')."\0".$username);
        $user = User::unguarded(fn () => User::query()->firstOrCreate(
            ['khanza_identity' => $identity],
            [
                'name' => $name,
                'email' => $identity.'@khanza.invalid',
                'password' => Str::random(64),
                'email_verified_at' => now(),
            ],
        ));

        $user->forceFill([
            'name' => $name,
            'khanza_admin' => $isAdmin,
            'khanza_doctor_code' => $doctor->kd_dokter ?? null,
            'khanza_staff_code' => $staff->nik ?? null,
            'khanza_outpatient_access' => ($account->tindakan_ralan ?? null) === 'true',
        ])->save();

        return $user;
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages([Fortify::username() => 'Login Khanza sementara tidak tersedia.']);
    }
}
