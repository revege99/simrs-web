<?php

use App\Actions\KhanzaAccounts;
use App\Actions\KhanzaMenu;
use App\Actions\KioskNumberFormat;
use Flux\Flux;
use Livewire\Component;

new class extends Component
{
    public int $digits = 6;

    public bool $separated = true;

    public string $separator = '-';

    public string $groups = '2-2-2';

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless(isset(app(KhanzaMenu::class)->visible($user)['pengaturan-kios']), 403);
        if (config('simrs.khanza_auth.enabled')) {
            abort_unless(app(KhanzaAccounts::class)->isActiveAdmin($user), 403);
        }
    }

    public function mount(KioskNumberFormat $format): void
    {
        $settings = $format->settings();
        $this->digits = $settings['rm_digits'];
        $this->separated = $settings['rm_use_separator'];
        $this->separator = $settings['rm_separator'];
        $this->groups = $settings['rm_groups'];
    }

    public function save(KioskNumberFormat $format): void
    {
        $data = $this->validate([
            'digits' => ['required', 'integer', 'min:1', 'max:15'],
            'separated' => ['required', 'boolean'],
            'separator' => ['required', 'in:-,.,/'],
            'groups' => ['required', 'max:29', 'regex:/^([1-9]|1[0-5])(?:-([1-9]|1[0-5]))*$/D'],
        ]);
        $format->save([
            'rm_digits' => $data['digits'], 'rm_use_separator' => $data['separated'],
            'rm_separator' => $data['separator'], 'rm_groups' => $data['groups'],
        ]);
        Flux::toast(heading: 'Pengaturan kios tersimpan', text: 'Format baru berlaku untuk nomor RM yang dibuat berikutnya.', variant: 'success');
    }
};
