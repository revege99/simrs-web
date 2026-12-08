<?php

use App\Actions\PcareClient;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $reference = '';

    public string $startDate = '';

    public string $endDate = '';

    #[Locked]
    public array $appliedDates = [];

    public function mount(): void
    {
        $this->startDate = $this->endDate = now('Asia/Jakarta')->toDateString();
        $this->appliedDates = [$this->startDate, $this->endDate];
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

    public function applyDateFilter(): void
    {
        $dates = validator(
            ['start' => $this->startDate, 'end' => $this->endDate],
            ['start' => ['required', 'date_format:Y-m-d'], 'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start']],
        );
        if ($dates->fails()) {
            Flux::toast(heading: 'Periksa rentang tanggal', text: 'Isi kedua tanggal dan pastikan tanggal akhir sama dengan atau setelah tanggal awal.', variant: 'danger');

            return;
        }

        $this->appliedDates = [$this->startDate, $this->endDate];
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
        [$startDate, $endDate] = $this->appliedDates;
        $start = CarbonImmutable::parse($startDate, 'Asia/Jakarta')->startOfDay()->utc();
        $end = CarbonImmutable::parse($endDate, 'Asia/Jakarta')->startOfDay()->addDay()->utc();

        return DB::table('bridging_logs as log')
            ->leftJoin('users as operator', 'operator.id', '=', 'log.user_id')
            ->select('log.*', 'operator.name as operator_name')
            ->when($reference !== '', fn ($query) => $query->whereLike('log.reference', $reference.'%'))
            ->where('log.created_at', '>=', $start)
            ->where('log.created_at', '<', $end)
            ->orderByDesc('log.created_at')->orderByDesc('log.id')->simplePaginate(15);
    }
};
