<?php

use App\Actions\KhanzaMenu;
use App\Actions\PcareClient;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public ?array $doctors = null;

    public function boot(KhanzaMenu $menus): void
    {
        abort_unless(isset($menus->visible(auth()->user())['referensi-dokter-pcare']), 403);
    }

    public function loadDoctors(PcareClient $pcare): void
    {
        $this->resetValidation('pcare');
        try {
            $this->doctors = $pcare->doctorReferences();
        } catch (Throwable) {
            $this->addError('pcare', 'Referensi dokter belum dapat diambil. Periksa koneksi dan konfigurasi PCare, lalu coba lagi.');
        }
    }
};
