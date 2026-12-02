<?php

use App\Actions\KhanzaMenu;
use App\Actions\PcareClient;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public string $type = 'kartu';

    public string $number = '';

    #[Locked]
    public ?array $result = null;

    public function boot(): void
    {
        abort_unless(isset(app(KhanzaMenu::class)->visible(auth()->user())['anjungan']), 403);
    }

    public function lookup(PcareClient $client): void
    {
        $this->result = null;
        $data = $this->validate([
            'type' => ['required', 'in:kartu,nik'],
            'number' => ['required', 'regex:'.($this->type === 'nik' ? '/\A[0-9]{16}\z/' : '/\A[0-9]{13}\z/')],
        ], ['number.regex' => 'Masukkan 13 digit nomor kartu atau 16 digit NIK sesuai jenis pencarian.']);

        $userId = auth()->id();
        $result = RateLimiter::attempt('pcare-peserta:'.$userId, 15, fn () => $client->participant($data['type'], $data['number'], (int) $userId, request()->ip()), 60);
        if ($result === false) {
            $this->addError('number', 'Batas pencarian telah tercapai. Coba lagi dalam satu menit.');

            return;
        }

        $this->result = $result;
    }
};
