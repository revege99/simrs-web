<?php

use App\Actions\PcareClient;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $reference = '';

    public string $logDate = '';

    public function mount(): void
    {
        $this->logDate = now('Asia/Jakarta')->toDateString();
    }

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless($user?->hasVerifiedEmail() && $user->khanza_admin, 403);
    }

    public function updatedReference(): void
    {
        $this->resetPage();
    }

    public function updatedLogDate(): void
    {
        $this->resetPage();
    }

    #[Renderless]
    public function postmanRequest(int $id, string $number, PcareClient $client): array
    {
        $entry = DB::table('bridging_logs')->where('id', $id)->where('service', 'PCare')
            ->where('method', 'GET')->where('operation', 'Cek Peserta')->first(['url']);
        abort_if($entry === null, 404);

        $nik = str_contains($entry->url, '/peserta/nik/');
        $number = trim($number);
        if (! preg_match($nik ? '/\A[0-9]{16}\z/' : '/\A[0-9]{13}\z/', $number)) {
            return ['error' => $nik ? 'Masukkan NIK 16 digit.' : 'Masukkan nomor kartu 13 digit.'];
        }

        $command = $client->prepareParticipantCurl($nik ? 'nik' : 'kartu', $number);

        return $command === null
            ? ['error' => 'Konfigurasi PCare belum lengkap atau Base URL belum menggunakan HTTPS.']
            : ['command' => $command];
    }

    #[Computed]
    public function entries(): Paginator
    {
        $reference = substr(trim($this->reference), 0, 36);

        $query = DB::table('bridging_logs as log')
            ->leftJoin('users as operator', 'operator.id', '=', 'log.user_id')
            ->select('log.*', 'operator.name as operator_name')
            ->when($reference !== '', fn ($query) => $query->whereLike('log.reference', $reference.'%'));

        if (validator(['date' => $this->logDate], ['date' => ['required', 'date_format:Y-m-d']])->passes()) {
            $start = CarbonImmutable::parse($this->logDate, 'Asia/Jakarta')->startOfDay();
            $query->where('log.created_at', '>=', $start->utc())
                ->where('log.created_at', '<', $start->addDay()->utc());
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query->orderByDesc('log.created_at')->orderByDesc('log.id')->simplePaginate(15);
    }
};
