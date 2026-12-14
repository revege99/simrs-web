<?php

use App\Actions\ReadPcareVisitHistory;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $medicalRecordNumber = '';

    public string $patientSearch = '';

    #[Locked]
    public string $patientName = '';

    #[Locked]
    public ?string $searchedPatient = null;

    #[Locked]
    public bool $patientPickerOpen = false;

    public function boot(): void
    {
        Gate::authorize('view-khanza-cppt');
    }

    public function updatedMedicalRecordNumber(): void
    {
        $this->clearHistory();
    }

    public function updatedPatientSearch(): void
    {
        $this->resetPage('patientsPage');
    }

    public function openPatientPicker(): void
    {
        $this->reset('patientSearch');
        $this->resetPage('patientsPage');
        $this->patientPickerOpen = true;
        $this->modal('pcare-visit-patient-picker')->show();
    }

    public function closePatientPicker(): void
    {
        $this->patientPickerOpen = false;
    }

    public function selectPatient(string $number): void
    {
        abort_unless($this->patientPickerOpen, 404);
        $patient = $this->findPatient($number);
        if ($patient === null) {
            return;
        }

        $this->clearHistory();
        $this->medicalRecordNumber = $patient->no_rkm_medis;
        $this->patientName = $patient->nm_pasien;
        $this->closePatientPicker();
        $this->modal('pcare-visit-patient-picker')->close();
    }

    public function searchVisits(): void
    {
        $this->clearHistory();
        $this->medicalRecordNumber = trim($this->medicalRecordNumber);
        $this->validate(['medicalRecordNumber' => ['required', 'string', 'max:15']],
            attributes: ['medicalRecordNumber' => 'No. Rekam Medis']);
        $patient = $this->findPatient($this->medicalRecordNumber);
        if ($patient === null) {
            return;
        }

        $this->patientName = $patient->nm_pasien;
        $this->searchedPatient = $patient->no_rkm_medis;
    }

    #[Computed]
    public function patients(): ?Paginator
    {
        $search = mb_substr(trim($this->patientSearch), 0, 75);
        $pattern = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $search).'%';

        try {
            return DB::connection('khanza')->table('pasien')
                ->when($search !== '', fn (Builder $patients) => $patients->where(fn (Builder $matches) => $matches
                    ->whereRaw("no_rkm_medis LIKE ? ESCAPE '='", [$pattern])
                    ->orWhereRaw("nm_pasien LIKE ? ESCAPE '='", [$pattern])))
                ->orderBy('nm_pasien')->orderBy('no_rkm_medis')
                ->simplePaginate(12, ['no_rkm_medis', 'nm_pasien', 'no_peserta', 'no_ktp', 'alamat', 'tmp_lahir', 'tgl_lahir', 'nm_ibu'], 'patientsPage');
        } catch (QueryException) {
            return null;
        }
    }

    #[Computed]
    public function history(): ?Paginator
    {
        return $this->searchedPatient === null ? null : app(ReadPcareVisitHistory::class)->forPatient($this->searchedPatient);
    }

    private function clearHistory(): void
    {
        $this->reset(['patientName', 'searchedPatient']);
        $this->resetValidation('medicalRecordNumber');
        $this->resetPage('bridgingPage');
        unset($this->history);
    }

    private function findPatient(string $number): ?object
    {
        try {
            $patient = DB::connection('khanza')->table('pasien')->where('no_rkm_medis', $number)->first(['no_rkm_medis', 'nm_pasien']);
        } catch (QueryException) {
            $this->addError('medicalRecordNumber', 'Data pasien sementara tidak dapat dimuat.');

            return null;
        }

        if ($patient === null) {
            $this->addError('medicalRecordNumber', 'No. Rekam Medis tidak ditemukan.');
        }

        return $patient;
    }
};
