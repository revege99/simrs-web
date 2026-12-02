<?php

use App\Actions\KhanzaMenu;
use App\Actions\PcareClient;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public bool $showSpecialists = false;

    #[Locked]
    public array $specialists = [];

    #[Locked]
    public ?array $subspecialists = null;

    #[Locked]
    public ?array $specialist = null;

    public function boot(KhanzaMenu $menus): void
    {
        abort_unless(isset($menus->visible(auth()->user())['referensi-subspesialis-pcare']), 403);
    }

    public function openSpecialists(PcareClient $pcare): void
    {
        $this->resetValidation('specialists');
        $this->specialists = [];
        $this->showSpecialists = true;
        try {
            $this->specialists = $pcare->specialistReferences();
        } catch (Throwable) {
            $this->addError('specialists', 'Referensi spesialis belum dapat diambil. Periksa konfigurasi PCare dan coba lagi.');
        }
    }

    public function selectSpecialist(int $index): void
    {
        abort_unless($this->showSpecialists && isset($this->specialists[$index]), 422);
        $this->specialist = $this->specialists[$index];
        $this->subspecialists = null;
        $this->resetValidation('pcare');
        $this->showSpecialists = false;
    }

    public function loadSubspecialists(PcareClient $pcare): void
    {
        $this->resetValidation('pcare');
        if ($this->specialist === null) {
            $this->addError('pcare', 'Pilih spesialis terlebih dahulu.');

            return;
        }

        try {
            $this->subspecialists = $pcare->subspecialistReferences($this->specialist['code']);
        } catch (Throwable) {
            $this->addError('pcare', 'Referensi subspesialis belum dapat diambil. Periksa konfigurasi PCare dan coba lagi.');
        }
    }
};
