<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class KhanzaMenu
{
    public function visible(?User $user): array
    {
        return $user === null ? [] : once(function () use ($user): array {
            $menus = $this->filter($user);
            if ($user->can('manage-khanza-registration')) {
                $menus['antrean-terkirim-pcare'] = config('simrs.additional_menus.antrean-terkirim-pcare');
            } else {
                unset($menus['antrean-terkirim-pcare']);
            }

            if ($user->can('view-khanza-cppt')) {
                $menus['monitoring'] = config('simrs.additional_menus.monitoring');
                $menus['kunjungan-pcare'] = config('simrs.additional_menus.kunjungan-pcare');
                $menus['cek-kunjungan'] = config('simrs.additional_menus.cek-kunjungan');
            }

            return $menus;
        });
    }

    private function filter(User $user): array
    {
        $menus = config('simrs.additional_menus');
        if (! $user->hasVerifiedEmail()) {
            return [];
        }

        if ($user->khanza_admin) {
            return $menus;
        }

        $username = $user->khanza_staff_code ?? $user->khanza_doctor_code;
        $key = config('simrs.khanza_auth.identifier_key');
        if ($user->khanza_identity === null || ! filled($username) || ! filled($key)) {
            return [];
        }

        $permissions = array_values(array_unique(array_filter(array_column($menus, 'permission'))));
        try {
            $rights = DB::connection('khanza')->table('user')
                ->whereRaw('id_user = AES_ENCRYPT(?, ?)', [$username, $key])->first($permissions);
        } catch (QueryException) {
            return [];
        }

        return array_filter($menus, fn (array $menu): bool => $menu['permission'] !== null
            && ($rights->{$menu['permission']} ?? null) === 'true');
    }

    public function links(User $user): array
    {
        $links = [];
        foreach (config('simrs.modules') as $slug => $module) {
            $links[] = ['label' => $module['label'], 'icon' => $module['icon'], 'url' => route($slug === 'dashboard' ? 'dashboard' : $slug.'.index')];
        }
        foreach ($this->visible($user) as $slug => $module) {
            $links[] = [
                'label' => $module['label'],
                'icon' => $module['icon'],
                'icon_asset' => $module['icon_asset'] ?? null,
                'url' => $slug === 'anjungan' ? route('kiosk.index') : route('menu.show', $slug),
                'new_tab' => $module['new_tab'] ?? false,
            ];
        }
        if ($user->can('view-khanza-cppt')) {
            $links[] = [
                'label' => 'Waktu Tunggu PCare',
                'icon' => 'clock',
                'url' => route('pcare.waiting-time'),
            ];
            $links[] = ['label' => 'Waktu Layanan Poli', 'icon' => 'clock', 'url' => route('pcare.service-time')];
            $links[] = [
                'label' => 'Display',
                'icon' => 'computer-desktop',
                'url' => route('rawat-jalan.queue-display'),
                'new_tab' => true,
            ];
        }

        return $links;
    }
}
