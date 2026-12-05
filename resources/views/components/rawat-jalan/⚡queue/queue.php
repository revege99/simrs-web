<?php

use App\Actions\CallOutpatientQueue;
use App\Concerns\FiltersKhanzaVisits;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    use FiltersKhanzaVisits {
        applyVisitFilters as private applyVisitDateRange;
    }

    public string $selectedVisit = '';

    #[Locked]
    public ?array $callSelection = null;

    public function prepareCall(string $mode, CallOutpatientQueue $queue): void
    {
        Gate::authorize('view-khanza-cppt');
        abort_unless(in_array($mode, ['direct', 'next', 'skipped'], true), 404);
        $this->resetValidation('queueCall');
        $this->callSelection = null;
        $signedInDoctor = auth()->user()->khanza_doctor_code;
        $doctor = $signedInDoctor;
        $clinic = $selected = null;
        if ($mode !== 'next' || $signedInDoctor === null) {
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
            $this->addError('queueCall', 'Tidak ada pasien yang bisa dipanggil pada antrean ini.');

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

    public function mount(): void
    {
        $this->initializeVisitFilters(now('Asia/Jakarta')->toDateString());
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
            return $this->filteredVisitQuery()
                ->leftJoin('registrasi_prolanis as participation', 'participation.no_rawat', '=', 'visits.no_rawat')
                ->where('visits.status_lanjut', 'Ralan')
                ->select(
                    'visits.no_rawat', 'visits.tgl_registrasi', 'visits.kd_poli', 'visits.kd_dokter', 'doctors.nm_dokter', 'visits.no_rkm_medis', 'patients.nm_pasien',
                    'clinics.nm_poli', 'visits.kd_pj', 'payers.png_jawab', 'visits.stts', 'visits.status_bayar',
                    'participation.peserta_prolanis', 'participation.peserta_prb',
                )
                ->get();
        } catch (QueryException) {
            return null;
        }
    }
};
