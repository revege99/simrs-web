<?php

use App\Actions\WriteKhanzaRegistration;
use App\Actions\ManageRegistrationPatients;
use App\Actions\KioskRegions;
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
    use FiltersKhanzaVisits {
        applyVisitFilters as private applyVisitDateRange;
        updatedFilterSearch as private rememberVisitSearch;
    }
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

    public array $patientForm = [];

    public array $patientRegionIds = [];

    public bool $usePatientAddressForGuarantor = false;

    private const PATIENT_REGIONS = ['provinces', 'regencies', 'districts', 'villages'];

    public array $checkedPatients = [];

    #[Locked]
    public bool $patientFormOpen = false;

    #[Locked]
    public ?string $editingPatientNumber = null;

    #[Locked]
    public array $patientMergeSource = [];

    #[Locked]
    public array $patientMergeTarget = [];

    public string $patientMergeNumber = '';

    #[Locked]
    public array $patientsPendingDelete = [];

    #[Locked]
    public string $medicalRecordNumber = '';

    #[Locked]
    public string $patientName = '';

    #[Locked]
    public string $patientNik = '';

    #[Locked]
    public string $patientAddress = '';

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

    public array $selectedVisits = [];

    #[Locked]
    public array $deletingVisitNumbers = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasVerifiedEmail(), 403);
    }

    public function mount(): void
    {
        $this->initializeRegistrationTime();
        $this->initializeVisitFilters($this->registrationDate);
        $this->openRegistration();
    }

    private function initializeRegistrationTime(): void
    {
        $hospitalTime = now('Asia/Jakarta');
        $this->registrationDate = $hospitalTime->toDateString();
        $this->registrationTime = $hospitalTime->format('H:i:s');
    }

    public function applyVisitFilters(): void
    {
        try {
            $this->applyVisitDateRange();
        } catch (ValidationException $exception) {
            $this->toastRegistrationError($exception->validator->errors()->first());

            return;
        }
        $this->reset('selectedVisits');
    }

    public function updatedFilterSearch(): void
    {
        $this->rememberVisitSearch();
        $this->reset('selectedVisits');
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

        $this->dispatch('registration-form-open');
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
            $this->closeUpdateConfirmation();
            $this->toastRegistrationError($exception->validator->errors()->first());

            return;
        } catch (UniqueConstraintViolationException) {
            $this->closeUpdateConfirmation();
            $this->toastRegistrationError('No. Rawat sudah dipakai. Masukkan nomor lain.');

            return;
        } catch (QueryException) {
            $this->closeUpdateConfirmation();
            $this->toastRegistrationError('Registrasi tidak dapat disimpan ke Khanza. Periksa kembali sebelum mencoba lagi.');

            return;
        }

        $this->closeUpdateConfirmation();
        $this->resetRegistrationForm();
        unset($this->visits);
        $this->openRegistration();
        Flux::toast(
            heading: $editing ? 'Registrasi diperbarui' : 'Registrasi tersimpan',
            text: 'No. Rawat '.$data['visitNumber'].' telah '.($editing ? 'diperbarui' : 'tercatat').' di Khanza.',
            variant: $editing ? 'info' : 'success',
        );
    }

    private function toastRegistrationError(string $message): void
    {
        Flux::toast(heading: 'Periksa data registrasi', text: $message, variant: 'danger');
    }

    private function resetRegistrationForm(): void
    {
        $this->reset([
            'editingVisitNumber', 'editingVisitVersion', 'editingVisitStatus', 'confirmingVisitUpdate',
            'visitNumber', 'registrationNumber', 'doctorCode', 'clinicCode',
            'medicalRecordNumber', 'patientName', 'guarantor', 'payerCode',
            'patientNik', 'patientAddress',
            'cardNumber', 'patientDefaults', 'patientSearchOpen', 'numberingInitialized',
            'registrationClockRunning',
        ]);
        $this->resetValidation();
        $this->initializeRegistrationTime();
    }

    public function openVisitEdit(WriteKhanzaRegistration $writer, string $visitNumber): void
    {
        $canManage = Gate::allows('manage-khanza-registration');
        $doctor = auth()->user()->khanza_doctor_code;
        abort_unless($canManage || $doctor !== null, 403);
        $this->resetValidation('visitAction');

        try {
            $visit = DB::connection('khanza')->table('reg_periksa as visits')
                ->leftJoin('pasien as patients', 'patients.no_rkm_medis', '=', 'visits.no_rkm_medis')
                ->where('visits.no_rawat', $visitNumber)
                ->when(! $canManage, fn ($query) => $query->where('visits.kd_dokter', $doctor))
                ->first([
                    'visits.no_rawat', 'visits.no_reg', 'visits.tgl_registrasi', 'visits.jam_reg',
                    'visits.kd_dokter', 'visits.kd_poli', 'visits.no_rkm_medis', 'visits.p_jawab',
                    'visits.kd_pj', 'visits.stts', 'patients.nm_pasien', 'patients.no_peserta', 'patients.no_ktp', 'patients.alamat',
                ]);
        } catch (QueryException) {
            $this->toastRegistrationError('Data kunjungan Khanza sementara tidak dapat dimuat.');

            return;
        }

        if ($visit === null) {
            $this->toastRegistrationError('Kunjungan sudah tidak ditemukan di Khanza.');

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
        $this->patientNik = trim((string) $visit->no_ktp);
        $this->patientAddress = trim((string) $visit->alamat);
        $this->guarantor = (string) $visit->p_jawab;
        $this->payerCode = (string) $visit->kd_pj;
        $this->cardNumber = trim((string) $visit->no_peserta) ?: '';
        $this->patientDefaults = [
            'guarantor' => $this->guarantor,
            'payerCode' => $this->payerCode,
            'cardNumber' => $this->cardNumber,
        ];

        $this->dispatch('registration-form-open');
    }

    public function confirmVisitUpdate(): void
    {
        Gate::authorize('manage-khanza-registration');
        abort_if($this->editingVisitNumber === null, 404);
        $this->confirmingVisitUpdate = true;
        $this->modal('registration-update')->show();
        $this->dispatch('registration-focus', target: 'registration-cancel-update');
    }

    public function cancelVisitUpdate(): void
    {
        if (! $this->confirmingVisitUpdate) {
            return;
        }
        $this->closeUpdateConfirmation();
        $this->dispatch('registration-focus', target: 'registration-request-update');
    }

    private function closeUpdateConfirmation(): void
    {
        if ($this->confirmingVisitUpdate) {
            $this->confirmingVisitUpdate = false;
            $this->modal('registration-update')->close();
        }
    }

    public function confirmVisitDeletion(?string $visitNumber = null): void
    {
        Gate::authorize('manage-khanza-registration');
        $requested = $visitNumber === null ? $this->selectedVisits : [$visitNumber];
        $visible = ($this->visits ?? collect())->pluck('no_rawat')->all();
        $numbers = array_values(array_unique(array_filter($requested, fn (mixed $number): bool => is_string($number) && in_array($number, $visible, true))));
        if ($numbers === [] || count($numbers) !== count($requested)) {
            $this->toastRegistrationError('Centang kunjungan yang tersedia di daftar untuk dihapus.');

            return;
        }

        $this->deletingVisitNumbers = $numbers;
        $this->modal('registration-delete')->show();
    }

    public function deleteVisit(WriteKhanzaRegistration $writer): void
    {
        Gate::authorize('manage-khanza-registration');
        abort_if($this->deletingVisitNumbers === [], 403);
        $numbers = $this->deletingVisitNumbers;

        try {
            $writer->deleteMany($numbers);
        } catch (ValidationException $exception) {
            $this->cancelVisitDeletion();
            $this->toastRegistrationError($exception->validator->errors()->first());

            return;
        } catch (QueryException) {
            $this->cancelVisitDeletion();
            $this->toastRegistrationError('Kunjungan tidak dapat dihapus. Periksa data terkait di Khanza.');

            return;
        }

        $this->reset('deletingVisitNumbers');
        $this->selectedVisits = array_values(array_filter($this->selectedVisits,
            fn (mixed $number): bool => is_string($number) && ! in_array($number, $numbers, true)));
        if (in_array($this->editingVisitNumber, $numbers, true)) {
            $this->openRegistration();
        }
        unset($this->visits);
        $this->modal('registration-delete')->close();
        Flux::toast(
            heading: 'Registrasi dihapus',
            text: count($numbers) === 1 ? 'No. Rawat '.$numbers[0].' telah dihapus dari Khanza.' : count($numbers).' registrasi telah dihapus dari Khanza.',
            variant: 'danger',
        );
    }

    public function cancelVisitDeletion(): void
    {
        if ($this->deletingVisitNumbers !== []) {
            $this->reset('deletingVisitNumbers');
            $this->modal('registration-delete')->close();
        }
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
                $this->toastRegistrationError('Urutan No. Rawat sudah mencapai batas enam digit.');
            }
        } catch (QueryException) {
            $this->toastRegistrationError('No. Rawat sementara tidak dapat diusulkan dari Khanza.');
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
                $this->toastRegistrationError('Prefiks dokter belum tercatat di Khanza. No. Registrasi dapat diisi manual.');

                return;
            }

            $numbers = $khanza->table('reg_periksa')
                ->where('tgl_registrasi', $this->registrationDate)
                ->where('kd_dokter', $this->doctorCode)
                ->pluck('no_reg');
            $number = $prefix.'-'.sprintf('%03d', $this->nextNumber($numbers, '/(?:^|-)([0-9]{1,8})$/D'));

            if (mb_strlen($number) > 8) {
                $this->toastRegistrationError('Prefiks dan urutan melebihi batas delapan karakter No. Registrasi.');

                return;
            }

            $this->registrationNumber = $number;
        } catch (QueryException) {
            $this->toastRegistrationError('No. Registrasi sementara tidak dapat diusulkan dari Khanza.');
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
        $this->reset(['patientSearch', 'patientFormOpen', 'editingPatientNumber', 'patientForm', 'checkedPatients', 'patientsPendingDelete']);
        $this->cancelPatientMerge();
        $this->resetValidation('medicalRecordNumber');
        $this->resetPage('patientPage');
        $this->patientSearchOpen = true;
        $this->modal('registration-patient-search')->show();
        $this->dispatch('registration-focus', target: 'registration-patient-search');
    }

    public function closePatientSearch(): void
    {
        if (! $this->patientSearchOpen) {
            return;
        }
        $this->patientSearchOpen = false;
        $this->reset(['patientFormOpen', 'editingPatientNumber', 'patientForm', 'checkedPatients', 'patientsPendingDelete']);
        $this->cancelPatientMerge();
        $this->modal('registration-patient-search')->close();
        $this->resetValidation('medicalRecordNumber');
        $this->dispatch('registration-focus', target: 'registration-open-patient-search');
    }

    public function selectPatient(string $medicalRecordNumber): void
    {
        abort_unless($this->patientSearchOpen, 404);
        $this->loadPatientIntoRegistration($medicalRecordNumber);
    }

    private function loadPatientIntoRegistration(string $medicalRecordNumber, bool $close = true): void
    {
        $validation = Validator::make(
            ['medicalRecordNumber' => $medicalRecordNumber],
            ['medicalRecordNumber' => ['required', 'string', 'max:15']],
        );
        if ($validation->fails()) {
            $this->toastRegistrationError($validation->errors()->first());

            return;
        }

        try {
            $patient = DB::connection('khanza')->table('pasien')
                ->select('no_rkm_medis', 'nm_pasien', 'namakeluarga', 'kd_pj', 'no_peserta', 'no_ktp', 'alamat')
                ->where('no_rkm_medis', $medicalRecordNumber)
                ->first();
        } catch (QueryException) {
            $this->toastRegistrationError('Data pasien Khanza sementara tidak dapat diakses.');

            return;
        }

        if ($patient === null) {
            $this->toastRegistrationError('Pasien tidak ditemukan. Pilih pasien lain.');

            return;
        }

        $this->medicalRecordNumber = $patient->no_rkm_medis;
        $this->patientName = trim((string) $patient->nm_pasien);
        $this->patientNik = trim((string) $patient->no_ktp);
        $this->patientAddress = trim((string) $patient->alamat);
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
        if (! $close) {
            return;
        }
        $this->patientSearchOpen = false;
        $this->modal('registration-patient-search')->close();

        $focus = match (true) {
            $this->doctorCode === '' => 'registration-doctor',
            $this->clinicCode === '' => 'registration-clinic',
            $this->guarantor === '' => 'registration-guarantor',
            $this->payerCode === '' => 'registration-payer',
            default => 'registration-card',
        };

        $this->dispatch('registration-focus', target: $focus);
    }

    public function beginPatientForm(ManageRegistrationPatients $writer, ?string $number = null): void
    {
        Gate::authorize($number === null ? 'create-delete-khanza-patients' : 'edit-khanza-patients');
        abort_unless($this->patientSearchOpen, 404);
        try {
            if ($this->patientFormOptions === null) {
                $this->toastRegistrationError('Pilihan data pasien Khanza sementara tidak dapat dimuat.');

                return;
            }
            $this->patientForm = $writer->form($number);
        } catch (ValidationException $exception) {
            $this->toastRegistrationError($exception->validator->errors()->first());

            return;
        } catch (QueryException) {
            $this->toastRegistrationError('Form pasien belum dapat dibuka. Periksa data dan pengaturan nomor RM di Khanza.');

            return;
        }
        $this->editingPatientNumber = $number;
        $this->reset('patientRegionIds');
        $this->reset('usePatientAddressForGuarantor');
        $this->patientFormOpen = true;
        $this->dispatch('registration-focus', target: 'patient-form-name');
    }

    public function cancelPatientForm(): void
    {
        $this->reset(['patientFormOpen', 'editingPatientNumber', 'patientForm', 'patientRegionIds', 'patientsPendingDelete']);
    }

    public function updatedPatientRegionIds(mixed $value, ?string $level): void
    {
        $index = array_search($level, self::PATIENT_REGIONS, true);
        if ($index === false) {
            return;
        }

        foreach (array_slice(self::PATIENT_REGIONS, $index + 1) as $child) {
            unset($this->patientRegionIds[$child]);
        }
    }

    #[Computed]
    public function patientRegionOptions(): array
    {
        $options = [];
        $parent = null;
        try {
            foreach (self::PATIENT_REGIONS as $level) {
                $options[$level] = app(KioskRegions::class)->options($level, $parent);
                $selected = $this->patientRegionIds[$level] ?? null;
                if (! is_string($selected) || ! in_array($selected, array_map('strval', array_column($options[$level], 'id')), true)) {
                    break;
                }
                $parent = $selected;
            }
        } catch (\Throwable) {
            $this->toastRegistrationError('Daftar wilayah belum dapat dimuat. Coba kembali.');
        }

        return $options;
    }

    public function savePatient(ManageRegistrationPatients $writer, KioskRegions $regions): void
    {
        Gate::authorize($this->editingPatientNumber === null ? 'create-delete-khanza-patients' : 'edit-khanza-patients');
        abort_unless($this->patientSearchOpen && $this->patientFormOpen, 404);
        $editing = $this->editingPatientNumber !== null;
        try {
            $form = $this->patientForm;
            if (array_filter($this->patientRegionIds) !== []) {
                $ids = Validator::make($this->patientRegionIds, [
                    'provinces' => ['required', 'string', 'digits:2'], 'regencies' => ['required', 'string', 'digits:4'],
                    'districts' => ['required', 'string', 'digits:7'], 'villages' => ['required', 'string', 'digits:10'],
                ], [
                    '*.required' => 'Lengkapi pilihan wilayah sampai kelurahan/desa.',
                    '*.digits' => 'Pilihan wilayah tidak valid.',
                ])->validate();

                try {
                    $address = $regions->address([
                        'province_id' => $ids['provinces'], 'regency_id' => $ids['regencies'],
                        'district_id' => $ids['districts'], 'village_id' => $ids['villages'], 'alamat_detail' => '',
                    ]);
                } catch (ValidationException $exception) {
                    throw $exception;
                } catch (\Throwable) {
                    $this->toastRegistrationError('Pilihan wilayah belum dapat diverifikasi. Coba kembali.');

                    return;
                }

                foreach (['province', 'regency', 'district', 'village'] as $field) {
                    $form[$field] = $address[$field.'_name'];
                }
            }
            if ($this->usePatientAddressForGuarantor) {
                foreach (['alamatpj' => 'alamat', 'propinsipj' => 'province', 'kabupatenpj' => 'regency',
                    'kecamatanpj' => 'district', 'kelurahanpj' => 'village'] as $guarantorField => $patientField) {
                    $form[$guarantorField] = $form[$patientField] ?? '';
                }
            }
            $number = $writer->save($form, $this->editingPatientNumber);
        } catch (ValidationException $exception) {
            $this->toastRegistrationError($exception->validator->errors()->first());

            return;
        } catch (QueryException) {
            $this->toastRegistrationError('Data pasien belum dapat disimpan ke Khanza. Periksa kembali isian dan nomor RM.');

            return;
        }
        $this->cancelPatientForm();
        $this->reset('checkedPatients');
        $this->patientSearch = $number;
        $this->resetPage('patientPage');
        unset($this->patients, $this->visits);
        $this->loadPatientIntoRegistration($number, close: false);
        Flux::toast(heading: $editing ? 'Data pasien diperbarui' : 'Pasien baru tersimpan', text: 'No. Rekam Medis '.$number, variant: 'success');
    }

    #[Computed]
    public function patientFormOptions(): ?array
    {
        try {
            return app(ManageRegistrationPatients::class)->options();
        } catch (QueryException) {
            return null;
        }
    }

    public function confirmPatientDeletion(): void
    {
        Gate::authorize('create-delete-khanza-patients');
        abort_unless($this->patientSearchOpen && ! $this->patientFormOpen, 404);
        $selection = Validator::make(['records' => $this->checkedPatients], [
            'records' => ['required', 'array', 'list', 'max:100'], 'records.*' => ['required', 'string', 'max:15', 'distinct'],
        ]);
        if ($selection->fails()) {
            $this->toastRegistrationError('Centang pasien yang ingin dihapus (maksimal 100).');

            return;
        }
        $this->patientsPendingDelete = $selection->validated()['records'];
    }

    public function beginPatientMerge(string $number): void
    {
        Gate::authorize('merge-khanza-patients');
        abort_unless($this->patientSearchOpen && ! $this->patientFormOpen && $this->patientsPendingDelete === [], 404);
        $this->cancelPatientMerge();
        $this->patientMergeSource = $this->patientMergeIdentity($number);
    }

    public function previewPatientMerge(): void
    {
        Gate::authorize('merge-khanza-patients');
        abort_unless($this->patientSearchOpen && $this->patientMergeSource !== [], 404);
        $this->reset('patientMergeTarget');
        $number = trim($this->patientMergeNumber);
        if ($number === '' || mb_strlen($number) > 15 || $number === $this->patientMergeSource['no_rkm_medis']) {
            $this->toastRegistrationError('Masukkan nomor RM tujuan yang berbeda.');

            return;
        }
        $this->patientMergeTarget = $this->patientMergeIdentity($number);
    }

    private function patientMergeIdentity(string $number): array
    {
        try {
            $patient = DB::connection('khanza')->table('pasien')->where('no_rkm_medis', $number)
                ->first(['no_rkm_medis', 'nm_pasien', 'tgl_lahir', 'no_ktp']);
        } catch (QueryException) {
            $this->toastRegistrationError('Data pasien belum dapat dibaca dari Khanza.');

            return [];
        }
        if ($patient === null) {
            $this->toastRegistrationError('Nomor RM tidak ditemukan.');
        }

        return (array) $patient;
    }

    public function cancelPatientMerge(): void
    {
        $this->reset(['patientMergeSource', 'patientMergeTarget', 'patientMergeNumber']);
    }

    public function mergePatients(ManageRegistrationPatients $writer): void
    {
        Gate::authorize('merge-khanza-patients');
        abort_unless($this->patientSearchOpen && $this->patientMergeSource !== [] && $this->patientMergeTarget !== [], 404);
        $source = $this->patientMergeSource['no_rkm_medis'];
        $target = $this->patientMergeTarget['no_rkm_medis'];
        try {
            $writer->merge($source, $target);
        } catch (ValidationException $exception) {
            $this->toastRegistrationError($exception->validator->errors()->first());

            return;
        } catch (QueryException) {
            $this->toastRegistrationError('Gabung RM dibatalkan. Periksa data yang bentrok atau relasi pasien di Khanza.');

            return;
        }

        $this->cancelPatientMerge();
        $this->reset('checkedPatients');
        $this->patientSearch = $target;
        $this->resetPage('patientPage');
        unset($this->patients, $this->visits);
        if ($this->medicalRecordNumber === $source) {
            $this->loadPatientIntoRegistration($target, close: false);
        }
        Flux::toast(heading: 'Rekam medis digabung', text: 'Riwayat RM '.$source.' dipindahkan ke RM '.$target.'.', variant: 'success');
    }

    public function cancelPatientDeletion(): void
    {
        $this->reset('patientsPendingDelete');
    }

    public function deletePatients(ManageRegistrationPatients $writer): void
    {
        Gate::authorize('create-delete-khanza-patients');
        abort_unless($this->patientSearchOpen && $this->patientsPendingDelete !== [], 404);
        try {
            $writer->delete($this->patientsPendingDelete);
        } catch (ValidationException $exception) {
            $this->cancelPatientDeletion();
            $this->toastRegistrationError($exception->validator->errors()->first());

            return;
        } catch (QueryException) {
            $this->cancelPatientDeletion();
            $this->toastRegistrationError('Data pasien tidak dapat dihapus. Periksa data terkait di Khanza.');

            return;
        }
        $count = count($this->patientsPendingDelete);
        if (in_array($this->medicalRecordNumber, $this->patientsPendingDelete, true)) {
            $this->reset(['medicalRecordNumber', 'patientName', 'patientNik', 'patientAddress', 'patientDefaults',
                'guarantor', 'payerCode', 'cardNumber']);
        }
        $this->reset(['patientsPendingDelete', 'checkedPatients']);
        $this->resetPage('patientPage');
        unset($this->patients);
        Flux::toast(heading: 'Data pasien dihapus', text: $count.' data pasien telah dihapus.', variant: 'danger');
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
                    ->orWhereRaw("nm_pasien LIKE ? ESCAPE '='", ['%'.$pattern.'%'])
                    ->orWhereRaw("no_peserta LIKE ? ESCAPE '='", [$pattern.'%'])
                    ->orWhereRaw("no_ktp LIKE ? ESCAPE '='", [$pattern.'%'])
                    ->orWhereRaw("nm_ibu LIKE ? ESCAPE '='", ['%'.$pattern.'%'])))
                ->orderBy('nm_pasien')
                ->orderBy('no_rkm_medis')
                ->paginate(50, pageName: 'patientPage');
        } catch (QueryException) {
            $this->toastRegistrationError('Daftar pasien Khanza sementara tidak dapat dimuat.');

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
                ->orderBy('png_jawab')
                ->pluck('png_jawab', 'kd_pj');

            return $options;
        } catch (QueryException) {
            return null;
        }
    }
};
