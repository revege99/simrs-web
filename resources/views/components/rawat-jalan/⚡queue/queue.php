<?php

use App\Actions\AntrolClient;
use App\Actions\CallOutpatientQueue;
use App\Concerns\FiltersKhanzaVisits;
use Flux\Flux;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    use FiltersKhanzaVisits {
        applyVisitFilters as private applyVisitDateRange;
        visitFilterSessionKey as private baseVisitFilterSessionKey;
    }

    #[Locked]
    public bool $online = false;

    #[Locked]
    public ?string $callVisit = null;

    public string $selectedVisit = '';

    #[Locked]
    public ?array $callSelection = null;

    private const VISIT_STATUSES = ['Belum', 'Sudah', 'Batal', 'Berkas Diterima', 'Dirujuk', 'Meninggal', 'Dirawat', 'Pulang Paksa'];

    #[Locked]
    public ?array $statusSelection = null;

    public string $visitStatus = '';

    #[Locked]
    public ?array $cancelSelection = null;

    public string $cancellationReason = '';

    public function openQueueCancellation(string $number): void
    {
        Gate::authorize('view-khanza-cppt');
        $visit = $this->manageableVisit($number)->leftJoin('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->first(['reg_periksa.no_rawat', 'pasien.nm_pasien']);
        abort_if($visit === null, 404);

        $this->reset('cancellationReason');
        $this->resetValidation('cancellationReason');
        $this->cancelSelection = ['number' => $visit->no_rawat, 'patient' => $visit->nm_pasien];
        $this->modal('outpatient-cancel-antrol')->show();
    }

    public function confirmQueueCancellation(AntrolClient $antrol): void
    {
        Gate::authorize('view-khanza-cppt');
        abort_if($this->cancelSelection === null, 422);
        $this->cancellationReason = trim($this->cancellationReason);
        $this->validate(['cancellationReason' => ['required', 'string', 'max:255']], attributes: ['cancellationReason' => 'alasan pembatalan']);

        $number = $this->cancelSelection['number'];
        $visit = $this->manageableVisit($number)
            ->leftJoin('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->leftJoin('maping_poliklinik_pcare as mapping', 'mapping.kd_poli_rs', '=', 'reg_periksa.kd_poli')
            ->first(['reg_periksa.tgl_registrasi', 'pasien.no_peserta', 'mapping.kd_poli_pcare']);
        abort_if($visit === null, 404);

        $card = trim((string) $visit->no_peserta);
        $clinic = trim((string) $visit->kd_poli_pcare);
        if (! preg_match('/\A[0-9]{13}\z/', $card) || $clinic === '') {
            Flux::toast(heading: 'Antrean belum dibatalkan', text: 'Periksa nomor peserta dan mapping poli PCare.', variant: 'danger');

            return;
        }

        $db = DB::connection('khanza');
        if (! $db->getSchemaBuilder()->hasTable('antrean_fktp_cancellations')) {
            Flux::toast(heading: 'Antrean belum dibatalkan', text: 'Tabel pencatatan pembatalan Khanza belum tersedia.', variant: 'danger');

            return;
        }

        $result = $antrol->cancelQueue([
            'tanggalperiksa' => $visit->tgl_registrasi, 'kodepoli' => $clinic,
            'nomorkartu' => $card, 'alasan' => $this->cancellationReason,
        ], (int) auth()->id(), request()->ip());

        $success = $result['outcome'] === 'success';
        if ($success) {
            $this->cancelSelection = null;
            $this->modal('outpatient-cancel-antrol')->close();
            try {
                $db->transaction(function () use ($db, $number): void {
                    $visit = $this->manageableVisit($number);
                    if ((clone $visit)->lockForUpdate()->first(['no_rawat']) === null) {
                        throw new \RuntimeException('Kunjungan tidak tersedia saat mencatat pembatalan Antrol.');
                    }

                    $visit->update(['stts' => 'Batal']);
                    $cancellations = $db->table('antrean_fktp_cancellations');
                    if (! (clone $cancellations)->where('no_rawat', $number)->exists()) {
                        $cancellations->insert([
                            'no_rawat' => $number,
                            'status' => 'Batal',
                            'waktu_batal' => now('Asia/Jakarta')->toDateTimeString(),
                        ]);
                    }
                });
            } catch (QueryException | \RuntimeException $exception) {
                report($exception);
                Flux::toast(heading: 'Antrean BPJS dibatalkan', text: 'Khanza belum dapat menyimpan pembatalan. Periksa log bridging. Ref. '.$result['reference'], variant: 'warning');

                return;
            }
            unset($this->visits);
        }
        Flux::toast(heading: $success ? 'Antrean BPJS dibatalkan' : 'Antrean belum dibatalkan',
            text: $result['message'], variant: $success ? 'success' : 'danger');
    }

    #[Computed]
    public function visitStatuses(): array
    {
        return self::VISIT_STATUSES;
    }

    public function openVisitStatus(string $number): void
    {
        Gate::authorize('view-khanza-cppt');
        $visit = $this->manageableVisit($number)
            ->leftJoin('pasien', 'pasien.no_rkm_medis', '=', 'reg_periksa.no_rkm_medis')
            ->first(['reg_periksa.no_rawat', 'reg_periksa.stts', 'pasien.nm_pasien']);
        abort_if($visit === null, 404);

        $this->resetValidation('visitStatus');
        $this->statusSelection = ['number' => $visit->no_rawat, 'patient' => $visit->nm_pasien, 'status' => $visit->stts];
        $this->visitStatus = $visit->stts;
        $this->modal('outpatient-visit-status')->show();
    }

    public function saveVisitStatus(): void
    {
        Gate::authorize('view-khanza-cppt');
        abort_if($this->statusSelection === null, 422);
        $this->validate(['visitStatus' => ['required', Rule::in(self::VISIT_STATUSES)]], attributes: ['visitStatus' => 'status kunjungan']);

        $selection = $this->statusSelection;
        try {
            $updated = $this->visitStatus !== $selection['status'] && $this->manageableVisit($selection['number'])
                ->where('stts', $selection['status'])->update(['stts' => $this->visitStatus]) === 1;
        } catch (QueryException) {
            Flux::toast(heading: 'Status belum disimpan', text: 'Khanza belum dapat memperbarui status kunjungan.', variant: 'danger');

            return;
        }

        if (! $updated) {
            $this->addError('visitStatus', 'Status tidak berubah atau sudah diperbarui. Buka kembali pilihan status.');

            return;
        }

        $this->statusSelection = null;
        unset($this->visits);
        $this->modal('outpatient-visit-status')->close();
        Flux::toast(heading: 'Status diperbarui', text: 'Status kunjungan sekarang '.$this->visitStatus.'.', variant: 'success');
    }

    private function manageableVisit(string $number): Builder
    {
        $doctor = auth()->user()->khanza_doctor_code;

        return DB::connection('khanza')->table('reg_periksa')->where('reg_periksa.no_rawat', $number)
            ->where('reg_periksa.status_lanjut', 'Ralan')
            ->when($doctor !== null, fn (Builder $query) => $query->where('reg_periksa.kd_dokter', $doctor));
    }

    public function prepareCall(string $mode, CallOutpatientQueue $queue): void
    {
        abort_if($this->online, 403);
        Gate::authorize('view-khanza-cppt');
        abort_unless(in_array($mode, ['direct', 'next', 'skipped'], true), 404);
        abort_if($this->callVisit !== null && $mode !== 'direct', 404);
        $this->resetValidation('queueCall');
        $this->callSelection = null;
        $signedInDoctor = auth()->user()->khanza_doctor_code;
        $doctor = $signedInDoctor;
        $clinic = $selected = null;
        if ($this->callVisit !== null) {
            $visit = $this->manageableVisit($this->callVisit)->first(['no_rawat', 'kd_dokter', 'kd_poli']);
            abort_if($visit === null, 404);
            [$doctor, $clinic, $selected] = [$visit->kd_dokter, $visit->kd_poli, $visit];
        } elseif ($mode !== 'next' || $signedInDoctor === null) {
            $rows = ($this->visits ?? collect())->where('tgl_registrasi', now('Asia/Jakarta')->toDateString())->where('stts', '!=', 'Batal');
            $selected = $rows->firstWhere('no_rawat', $this->selectedVisit);
            if ($mode === 'direct' && $selected === null) {
                $this->addError('queueCall', 'Pilih pasien dari daftar kunjungan hari ini.');

                return;
            }
            $scopes = $rows->unique(fn (object $row): string => $row->kd_dokter.'|'.$row->kd_poli);
            $scope = $selected ?? ($scopes->count() === 1 ? $scopes->first() : null);
            if ($scope === null) {
                $this->addError('queueCall', 'Pilih satu baris untuk menentukan antrean dokter dan poli hari ini.');

                return;
            }
            abort_unless($signedInDoctor === null || $signedInDoctor === $scope->kd_dokter, 403);
            $doctor = $scope->kd_dokter;
            $clinic = $scope->kd_poli;
        }
        try {
            $candidate = $queue->announce($mode, $doctor, $clinic, $selected?->no_rawat);
        } catch (QueryException) {
            Flux::toast(heading: 'Panggilan belum terkirim', text: 'Data antrean Khanza sementara tidak dapat diakses.', variant: 'danger');

            return;
        }
        if ($candidate === null) {
            Flux::toast(heading: 'Antrean kosong', text: 'Tidak ada pasien yang bisa dipanggil pada antrean ini.', variant: 'danger');

            return;
        }
        $this->callSelection = [
            'mode' => $mode, 'doctor' => $doctor, 'clinic' => $candidate->kd_poli, 'clinicName' => $candidate->nm_poli,
            'visit' => $candidate->no_rawat, 'number' => $candidate->no_reg, 'patient' => $candidate->nm_pasien,
        ];
        $this->modal('outpatient-queue-call')->show();
    }

    public function confirmCall(string $status, CallOutpatientQueue $queue): void
    {
        abort_if($this->online, 403);
        Gate::authorize('view-khanza-cppt');
        $call = $this->callSelection;
        abort_unless($call !== null && in_array($status, ['hadir', 'tidak_hadir', 'skip'], true)
            && ($call['mode'] !== 'skipped' || $status !== 'skip'), 422);
        abort_unless(auth()->user()->khanza_doctor_code === null || auth()->user()->khanza_doctor_code === $call['doctor'], 403);
        $message = $queue->handle($call['mode'], $call['doctor'], $call['clinic'], $call['visit'],
            $status, (int) auth()->id(), request()->ip(), doctorWide: $call['mode'] === 'next' && auth()->user()->khanza_doctor_code !== null);
        $this->callSelection = null;
        $this->modal('outpatient-queue-call')->close();
        Flux::toast(heading: 'Pemanggilan antrean', text: $message);
        if ($this->callVisit !== null) {
            $this->dispatch('cppt-queue-call-confirmed');
        }
    }

    public function cancelCall(): void
    {
        $this->callSelection = null;
        $this->resetValidation('queueCall');
    }

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasVerifiedEmail(), 403);
    }

    public function mount(bool $online = false, ?string $callVisit = null): void
    {
        $this->online = $online;
        $this->callVisit = $callVisit;
        if ($callVisit !== null) {
            Gate::authorize('view-khanza-cppt');

            return;
        }

        $this->initializeVisitFilters(now('Asia/Jakarta')->toDateString());
    }

    private function visitFilterSessionKey(): string
    {
        return $this->baseVisitFilterSessionKey().($this->online ? '.online' : '');
    }

    public function applyVisitFilters(): void
    {
        try {
            $this->applyVisitDateRange();
        } catch (ValidationException $exception) {
            Flux::toast(heading: 'Periksa filter rawat jalan', text: $exception->validator->errors()->first(), variant: 'danger');
        }
    }

    #[Computed]
    public function visits(): ?Collection
    {
        try {
            $query = $this->filteredVisitQuery()
                ->join('maping_poliklinik_pcare as mapping', 'mapping.kd_poli_rs', '=', 'visits.kd_poli')
                ->where('mapping.polisakit', $this->online ? 'false' : 'true')
                ->leftJoin('registrasi_prolanis as participation', 'participation.no_rawat', '=', 'visits.no_rawat')
                ->where('visits.status_lanjut', 'Ralan')
                ->select(
                    'visits.no_rawat', 'visits.tgl_registrasi', 'visits.kd_poli', 'visits.kd_dokter', 'doctors.nm_dokter', 'visits.no_rkm_medis', 'patients.nm_pasien',
                    'clinics.nm_poli', 'visits.kd_pj', 'payers.png_jawab', 'visits.stts', 'visits.status_bayar',
                    'participation.peserta_prolanis', 'participation.peserta_prb',
                );
            if ($query->getConnection()->getSchemaBuilder()->hasTable('sumber_antrean')) {
                $query->leftJoin('sumber_antrean as queue_source', 'queue_source.no_rawat', '=', 'visits.no_rawat')
                    ->addSelect('queue_source.sumber');
            }

            return $query->get();
        } catch (QueryException) {
            return null;
        }
    }
};
