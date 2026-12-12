<?php

use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';

    public string $startDate = '';

    public string $endDate = '';

    #[Locked]
    public array $appliedDates = [];

    #[Locked]
    public ?array $pendingDeletion = null;

    public function boot(): void
    {
        Gate::authorize('manage-khanza-registration');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function mount(): void
    {
        $this->startDate = $this->endDate = now('Asia/Jakarta')->toDateString();
        $this->applyDates();
    }

    public function applyDates(): void
    {
        $this->appliedDates = $this->validate([
            'startDate' => ['required', 'date_format:Y-m-d'],
            'endDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:startDate'],
        ], attributes: ['startDate' => 'tanggal mulai', 'endDate' => 'tanggal akhir']);
        $this->resetPage();
        unset($this->rows);
    }

    #[Computed]
    public function rows(): ?LengthAwarePaginator
    {
        $search = mb_substr(trim($this->search), 0, 75);
        $pattern = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $search).'%';
        $endExclusive = CarbonImmutable::parse($this->appliedDates['endDate'], 'Asia/Jakarta')->addDay()->toDateString();

        try {
            return $this->queueWithPatients()
                ->where('queue.tgl_kirim', '>=', $this->appliedDates['startDate'].' 00:00:00')
                ->where('queue.tgl_kirim', '<', $endExclusive.' 00:00:00')
                ->when($search !== '', fn (Builder $queue) => $queue->where(fn (Builder $matches) => $matches
                    ->whereRaw("patients.nm_pasien LIKE ? ESCAPE '='", [$pattern])
                    ->orWhereRaw("visits.no_rkm_medis LIKE ? ESCAPE '='", [$pattern])
                    ->orWhereRaw("queue.no_rawat LIKE ? ESCAPE '='", [$pattern])))
                ->select('queue.id', 'queue.no_rawat', 'queue.tgl_kirim', 'queue.status_code', 'queue.worker_state',
                    'queue.message', 'visits.no_rkm_medis', 'patients.nm_pasien')
                ->orderByDesc('queue.tgl_kirim')->orderByDesc('queue.id')
                ->paginate(25);
        } catch (QueryException) {
            return null;
        }
    }

    public function confirmDeletion(int $id): void
    {
        $this->reset('pendingDeletion');

        try {
            $row = $this->queueWithPatients()->where('queue.id', $id)
                ->first(['queue.id', 'queue.no_rawat', 'queue.tgl_kirim', 'queue.worker_state', 'patients.nm_pasien']);
        } catch (QueryException) {
            Flux::toast(text: 'Catatan antrean tidak dapat dimuat.', variant: 'danger');

            return;
        }

        if ($row === null || $row->worker_state === 'sending') {
            Flux::toast(text: 'Catatan tidak tersedia atau masih dalam proses pengiriman.', variant: 'warning');

            return;
        }

        $this->pendingDeletion = (array) $row;
        $this->modal('sent-pcare-queue-delete')->show();
    }

    public function deleteQueue(): void
    {
        $selection = $this->pendingDeletion;
        if ($selection === null) {
            return;
        }

        try {
            $deleted = DB::connection('khanza')->table('antrean_terkirim_bpjs')
                ->where('id', $selection['id'])->where('no_rawat', $selection['no_rawat'])
                ->where('tgl_kirim', $selection['tgl_kirim'])
                ->where('worker_state', $selection['worker_state'])
                ->where(fn (Builder $queue) => $queue->whereNull('worker_state')->orWhere('worker_state', '<>', 'sending'))
                ->delete();
        } catch (QueryException) {
            Flux::toast(text: 'Catatan antrean tidak dapat dihapus.', variant: 'danger');

            return;
        }

        $this->cancelDeletion();
        $this->modal('sent-pcare-queue-delete')->close();
        $this->resetPage();
        unset($this->rows);

        if ($deleted === 0) {
            Flux::toast(text: 'Catatan antrean sudah berubah. Periksa daftar sebelum mencoba lagi.', variant: 'warning');

            return;
        }

        Flux::toast(text: 'Catatan antrean berhasil dihapus dari Khanza.', variant: 'success');
    }

    public function cancelDeletion(): void
    {
        $this->reset('pendingDeletion');
    }

    private function queueWithPatients(): Builder
    {
        return DB::connection('khanza')->table('antrean_terkirim_bpjs as queue')
            ->leftJoin('reg_periksa as visits', 'visits.no_rawat', '=', 'queue.no_rawat')
            ->leftJoin('pasien as patients', 'patients.no_rkm_medis', '=', 'visits.no_rkm_medis');
    }
};
