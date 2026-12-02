<?php

use App\Actions\WriteKhanzaRegistration;
use App\Concerns\FiltersKhanzaVisits;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use FiltersKhanzaVisits;
    use WithPagination;

    public string $registrationDate = '';

    public string $registrationTime = '';

    public bool $registrationClockRunning = true;

    public string $visitNumber = '';

    public string $registrationNumber = '';

    public string $doctorCode = '';

    public string $clinicCode = '';

    public string $guarantor = '';

    public string $payerCode = '';

    public string $cardNumber = '';

    public string $patientSearch = '';

    #[Locked]
    public bool $numberingInitialized = false;

    #[Locked]
    public bool $patientSearchOpen = false;

    #[Locked]
    public string $medicalRecordNumber = '';

    #[Locked]
    public string $patientName = '';

    #[Locked]
    public array $patientDefaults = [];

    #[Locked]
    public ?string $editingVisitNumber = null;

    #[Locked]
    public ?string $editingVisitVersion = null;

    #[Locked]
    public string $editingVisitStatus = '';

    #[Locked]
    public bool $confirmingVisitUpdate = false;

    #[Locked]
    public ?string $deletingVisitNumber = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasVerifiedEmail(), 403);
    }

    public function mount(): void
    {
        $this->initializeRegistrationTime();
        $this->initializeVisitFilters($this->registrationDate);
    }

    private function initializeRegistrationTime(): void
    {
        $hospitalTime = now('Asia/Jakarta');
        $this->registrationDate = $hospitalTime->toDateString();
        $this->registrationTime = $hospitalTime->format('H:i:s');
    }

    public function openRegistration(): void
    {
        if ($this->editingVisitNumber !== null) {
            $this->resetRegistrationForm();
        }

        if (! $this->numberingInitialized) {
            $this->updatedRegistrationDate();
            $this->numberingInitialized = true;
        }

        $this->modal('registration-input')->show();
    }

    public function saveRegistration(WriteKhanzaRegistration $writer): void
    {
        abort_if($this->editingVisitNumber !== null || ! $this->numberingInitialized, 403);
        $this->writeRegistration($writer);
    }

    public function updateVisit(WriteKhanzaRegistration $writer): void
    {
        Gate::authorize('manage-khanza-registration');
        abort_unless($this->confirmingVisitUpdate && $this->editingVisitNumber !== null, 403);
        $this->writeRegistration($writer, editing: true);
    }

    private function validatedRegistration(): array
    {
        $data = $this->validate([
            'visitNumber' => ['required', 'regex:/\A[0-9]{4}\/[0-9]{2}\/[0-9]{2}\/[0-9]{6}\z/'],
            'registrationNumber' => ['required', 'string', 'max:8'],
            'registrationDate' => ['required', 'date_format:Y-m-d'],
            'registrationTime' => ['required', 'regex:/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/'],
            'medicalRecordNumber' => ['required', 'string', 'max:15'],
            'doctorCode' => ['required', 'string', 'max:20'],
            'clinicCode' => ['required', 'string', 'max:5'],
            'guarantor' => ['string', 'max:100'],
            'payerCode' => ['required', 'string', 'max:3'],
        ], attributes: [
            'visitNumber' => 'No. Rawat',
            'registrationNumber' => 'No. Registrasi',
            'registrationDate' => 'Tanggal Registrasi',
            'registrationTime' => 'Jam Registrasi',
            'medicalRecordNumber' => 'No. Rekam Medis',
            'doctorCode' => 'Dokter Tujuan',
            'clinicCode' => 'Unit/Poli Tujuan',
            'guarantor' => 'Penanggung Jawab',
            'payerCode' => 'Jenis Bayar',
        ]);

        if (! str_starts_with($data['visitNumber'], str_replace('-', '/', $data['registrationDate']).'/')) {
            throw ValidationException::withMessages(['visitNumber' => 'Tanggal pada No. Rawat harus sama dengan Tanggal Registrasi.']);
        }

        return $data;
    }

    private function writeRegistration(WriteKhanzaRegistration $writer, bool $editing = false): void
    {
        $this->resetValidation(['saveRegistration', 'visitAction']);

        try {
            $data = $this->validatedRegistration();
            $writer->handle($data, $this->editingVisitNumber, $this->editingVisitVersion);
        } catch (ValidationException $exception) {
            $this->confirmingVisitUpdate = false;

            throw $exception;
        } catch (UniqueConstraintViolationException) {
            $this->confirmingVisitUpdate = false;
            $this->addError('visitNumber', 'No. Rawat sudah dipakai. Masukkan nomor lain.');

            return;
        } catch (QueryException) {
            $this->confirmingVisitUpdate = false;
            $this->addError('saveRegistration', 'Registrasi tidak dapat disimpan ke Khanza. Periksa kembali sebelum mencoba lagi.');

            return;
        }

        $this->resetRegistrationForm();
        unset($this->visits);
        $this->modal('registration-input')->close();
        Flux::toast(
            heading: $editing ? 'Registrasi diperbarui' : 'Registrasi tersimpan',
            text: 'No. Rawat '.$data['visitNumber'].' telah '.($editing ? 'diperbarui' : 'tercatat').' di Khanza.',
            variant: $editing ? 'info' : 'success',
        );
    }

    private function resetRegistrationForm(): void
    {
        $this->reset([
            'editingVisitNumber', 'editingVisitVersion', 'editingVisitStatus', 'confirmingVisitUpdate',
            'visitNumber', 'registrationNumber', 'doctorCode', 'clinicCode',
            'medicalRecordNumber', 'patientName', 'guarantor', 'payerCode',
            'cardNumber', 'patientDefaults', 'patientSearchOpen', 'numberingInitialized',
            'registrationClockRunning',
        ]);
        $this->resetValidation();
        $this->initializeRegistrationTime();
    }

    public function openVisitEdit(WriteKhanzaRegistration $writer, string $visitNumber): void
    {
        Gate::authorize('manage-khanza-registration');
        $this->resetValidation('visitAction');

        try {
            $visit = DB::connection('khanza')->table('reg_periksa as visits')
                ->leftJoin('pasien as patients', 'patients.no_rkm_medis', '=', 'visits.no_rkm_medis')
                ->where('visits.no_rawat', $visitNumber)
                ->first([
                    'visits.no_rawat', 'visits.no_reg', 'visits.tgl_registrasi', 'visits.jam_reg',
                    'visits.kd_dokter', 'visits.kd_poli', 'visits.no_rkm_medis', 'visits.p_jawab',
                    'visits.kd_pj', 'visits.stts', 'patients.nm_pasien', 'patients.no_peserta',
                ]);
        } catch (QueryException) {
            $this->addError('visitAction', 'Data kunjungan Khanza sementara tidak dapat dimuat.');

            return;
        }

        if ($visit === null) {
            $this->addError('visitAction', 'Kunjungan sudah tidak ditemukan di Khanza.');

            return;
        }

        $this->resetValidation();
        $this->reset(['patientSearchOpen', 'confirmingVisitUpdate', 'patientDefaults']);
        $this->editingVisitNumber = $this->visitNumber = $visit->no_rawat;
        $this->editingVisitVersion = $writer->version($visit);
        $this->editingVisitStatus = (string) $visit->stts;
        $this->registrationNumber = (string) $visit->no_reg;
        $this->registrationDate = (string) $visit->tgl_registrasi;
        $this->registrationTime = (string) $visit->jam_reg;
        $this->registrationClockRunning = false;
        $this->doctorCode = (string) $visit->kd_dokter;
        $this->clinicCode = (string) $visit->kd_poli;
        $this->medicalRecordNumber = (string) $visit->no_rkm_medis;
        $this->patientName = trim((string) $visit->nm_pasien);
        $this->guarantor = (string) $visit->p_jawab;
        $this->payerCode = (string) $visit->kd_pj;
        $this->cardNumber = trim((string) $visit->no_peserta) ?: '';
        $this->patientDefaults = [
            'guarantor' => $this->guarantor,
            'payerCode' => $this->payerCode,
            'cardNumber' => $this->cardNumber,
        ];

        $this->modal('registration-input')->show();
    }

    public function confirmVisitUpdate(): void
    {
        Gate::authorize('manage-khanza-registration');
        abort_if($this->editingVisitNumber === null, 404);
        $this->confirmingVisitUpdate = true;
        $this->dispatch('registration-focus', target: 'registration-cancel-update');
    }

    public function cancelVisitUpdate(): void
    {
        $this->confirmingVisitUpdate = false;
        $this->dispatch('registration-focus', target: 'registration-request-update');
    }

    public function confirmVisitDeletion(string $visitNumber): void
    {
        Gate::authorize('manage-khanza-registration');
        $this->resetValidation('visitAction');

        try {
            $exists = DB::connection('khanza')->table('reg_periksa')->where('no_rawat', $visitNumber)->exists();
        } catch (QueryException) {
            $this->addError('visitAction', 'Data kunjungan Khanza sementara tidak dapat dimuat.');

            return;
        }

        if (! $exists) {
            $this->addError('visitAction', 'Kunjungan sudah tidak ditemukan di Khanza.');

            return;
        }

        $this->deletingVisitNumber = $visitNumber;
        $this->modal('registration-delete')->show();
    }

    public function deleteVisit(WriteKhanzaRegistration $writer): void
    {
        Gate::authorize('manage-khanza-registration');
        abort_if($this->deletingVisitNumber === null, 403);
        $this->resetValidation('visitAction');
        $visitNumber = $this->deletingVisitNumber;

        try {
            $writer->delete($visitNumber);
        } catch (QueryException) {
            $this->addError('visitAction', 'Kunjungan tidak dapat dihapus. Periksa data terkait di Khanza.');

            return;
        }

        $this->reset('deletingVisitNumber');
        unset($this->visits);
        $this->modal('registration-delete')->close();
        Flux::toast(
            heading: 'Registrasi dihapus',
            text: 'No. Rawat '.$visitNumber.' telah dihapus dari Khanza.',
            variant: 'danger',
        );
    }

    public function cancelVisitDeletion(): void
    {
        $this->reset('deletingVisitNumber');
        $this->resetValidation('visitAction');
    }

    public function updatedRegistrationDate(): void
    {
        $this->visitNumber = '';
        $this->registrationNumber = '';
        $this->resetValidation(['visitNumber', 'registrationNumber']);

        if (! $this->hasValidRegistrationDate()) {
            return;
        }

        $datePrefix = str_replace('-', '/', $this->registrationDate).'/';

        try {
            $numbers = DB::connection('khanza')->table('reg_periksa')
                ->where('tgl_registrasi', $this->registrationDate)
                ->where('no_rawat', 'like', $datePrefix.'%')
                ->pluck('no_rawat');

            $sequence = $this->nextNumber($numbers, '/\/([0-9]{6})$/D');

            if ($sequence <= 999999) {
                $this->visitNumber = $datePrefix.sprintf('%06d', $sequence);
            } else {
                $this->addError('visitNumber', 'Urutan No. Rawat sudah mencapai batas enam digit.');
            }
        } catch (QueryException) {
            $this->addError('visitNumber', 'No. Rawat sementara tidak dapat diusulkan dari Khanza.');
        }

        $this->updatedDoctorCode();
    }

    public function updatedDoctorCode(): void
    {
        $this->registrationNumber = '';
        $this->resetValidation('registrationNumber');

        if ($this->doctorCode === '' || ! $this->hasValidRegistrationDate()) {
            return;
        }

        try {
            $khanza = DB::connection('khanza');
            $prefix = trim((string) $khanza->table('maping_dokter_kode')
                ->where('kd_dokter', $this->doctorCode)
                ->value('kode_prefix'));

            if ($prefix === '') {
                $this->addError('registrationNumber', 'Prefiks dokter belum tercatat di Khanza. No. Registrasi dapat diisi manual.');

                return;
            }

            $numbers = $khanza->table('reg_periksa')
                ->where('tgl_registrasi', $this->registrationDate)
                ->where('kd_dokter', $this->doctorCode)
                ->pluck('no_reg');
            $number = $prefix.'-'.sprintf('%03d', $this->nextNumber($numbers, '/(?:^|-)([0-9]{1,8})$/D'));

            if (mb_strlen($number) > 8) {
                $this->addError('registrationNumber', 'Prefiks dan urutan melebihi batas delapan karakter No. Registrasi.');

                return;
            }

            $this->registrationNumber = $number;
        } catch (QueryException) {
            $this->addError('registrationNumber', 'No. Registrasi sementara tidak dapat diusulkan dari Khanza.');
        }
    }

    private function hasValidRegistrationDate(): bool
    {
        return Validator::make(
            ['date' => $this->registrationDate],
            ['date' => ['required', 'date_format:Y-m-d']],
        )->passes();
    }

    /** @param Collection<int, string|null> $numbers */
    private function nextNumber(Collection $numbers, string $pattern): int
    {
        $last = 0;

        foreach ($numbers as $number) {
            if (preg_match($pattern, (string) $number, $matches) === 1) {
                $last = max($last, (int) $matches[1]);
            }
        }

        return $last + 1;
    }

    public function updatedPatientSearch(): void
    {
        $this->resetPage('patientPage');
    }

    public function openPatientSearch(): void
    {
        $this->reset('patientSearch');
        $this->resetValidation('medicalRecordNumber');
        $this->resetPage('patientPage');
        $this->patientSearchOpen = true;
        $this->dispatch('registration-focus', target: 'registration-patient-search');
    }

    public function closePatientSearch(): void
    {
        $this->patientSearchOpen = false;
        $this->resetValidation('medicalRecordNumber');
        $this->dispatch('registration-focus', target: 'registration-open-patient-search');
    }

    public function selectPatient(string $medicalRecordNumber): void
    {
        abort_unless($this->patientSearchOpen, 404);

        Validator::make(
            ['medicalRecordNumber' => $medicalRecordNumber],
            ['medicalRecordNumber' => ['required', 'string', 'max:15']],
        )->validate();

        try {
            $patient = DB::connection('khanza')->table('pasien')
                ->select('no_rkm_medis', 'nm_pasien', 'namakeluarga', 'kd_pj', 'no_peserta')
                ->where('no_rkm_medis', $medicalRecordNumber)
                ->first();
        } catch (QueryException) {
            $this->addError('medicalRecordNumber', 'Data pasien Khanza sementara tidak dapat diakses.');

            return;
        }

        if ($patient === null) {
            $this->addError('medicalRecordNumber', 'Pasien tidak ditemukan. Pilih pasien lain.');

            return;
        }

        $this->medicalRecordNumber = $patient->no_rkm_medis;
        $this->patientName = trim((string) $patient->nm_pasien);
        $cardNumber = trim((string) $patient->no_peserta);

        $defaults = [
            'guarantor' => trim((string) $patient->namakeluarga),
            'payerCode' => (string) $patient->kd_pj,
            'cardNumber' => $cardNumber === '0' ? '' : $cardNumber,
        ];

        foreach ($defaults as $field => $value) {
            if ($this->{$field} === ($this->patientDefaults[$field] ?? '')) {
                $this->{$field} = $value;
            }
        }

        $this->patientDefaults = $defaults;
        $this->resetValidation('medicalRecordNumber');
        $this->patientSearchOpen = false;

        $focus = match (true) {
            $this->doctorCode === '' => 'registration-doctor',
            $this->clinicCode === '' => 'registration-clinic',
            $this->guarantor === '' => 'registration-guarantor',
            $this->payerCode === '' => 'registration-payer',
            default => 'registration-card',
        };

        $this->dispatch('registration-focus', target: $focus);
    }

    #[Computed]
    public function patients(): ?LengthAwarePaginator
    {
        $search = mb_substr(trim($this->patientSearch), 0, 75);
        $pattern = $this->escapeLikePattern($search);

        try {
            return DB::connection('khanza')->table('pasien')
                ->select('no_rkm_medis', 'nm_pasien', 'no_peserta', 'no_ktp', 'alamat', 'tmp_lahir', 'tgl_lahir', 'nm_ibu')
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereRaw("no_rkm_medis LIKE ? ESCAPE '='", [$pattern.'%'])
                    ->orWhereRaw("nm_pasien LIKE ? ESCAPE '='", ['%'.$pattern.'%'])))
                ->orderBy('nm_pasien')
                ->orderBy('no_rkm_medis')
                ->paginate(10, pageName: 'patientPage');
        } catch (QueryException) {
            return null;
        }
    }

    #[Computed]
    public function visits(): ?Collection
    {
        try {
            return $this->filteredVisitQuery()
                ->select(
                    'visits.no_reg', 'visits.no_rawat', 'visits.tgl_registrasi', 'visits.jam_reg', 'visits.no_rkm_medis',
                    'patients.nm_pasien', 'doctors.nm_dokter', 'clinics.nm_poli', 'payers.png_jawab', 'visits.stts',
                )
                ->get();
        } catch (QueryException) {
            return null;
        }
    }

    #[Computed]
    public function options(): ?array
    {
        $options = $this->visitFilterOptions;

        if ($options === []) {
            return null;
        }

        try {
            $options['payers'] = DB::connection('khanza')->table('penjab')
                ->where(fn ($query) => $query->where('status', '1')->orWhere('kd_pj', $this->payerCode))
                ->orderBy('png_jawab')
                ->pluck('png_jawab', 'kd_pj');

            return $options;
        } catch (QueryException) {
            return null;
        }
    }
};
