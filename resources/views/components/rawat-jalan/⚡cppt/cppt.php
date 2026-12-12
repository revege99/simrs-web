<?php

use App\Actions\CpptCatalog;
use App\Actions\DeleteCpptRecords;
use App\Actions\PcareClient;
use App\Actions\ReadCpptPatientHistory;
use App\Actions\SavePcareBridging;
use App\Actions\WriteCpptCatalog;
use Flux\Flux;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Locked]
    public bool $patientHistoryOpen = false;

    #[Locked]
    public string $patientHistoryTab = 'kunjungan';

    #[Locked]
    public string $patientHistoryVisit = '';

    #[Locked]
    public ?string $openSoapVisit = null;

    public int $soapVisitLimit = 5;

    #[Locked]
    public int $appliedSoapVisitLimit = 5;

    #[Locked]
    public bool $examinerPickerOpen = false;

    #[Locked]
    public ?string $selectedExaminerName = null;

    #[Locked]
    public ?string $selectedExaminerCode = null;

    public string $examinerSearch = '';

    private const PCARE_HISTORY = [
        'kunjungan' => ['pcare_kunjungan_umum', 'Kunjungan'],
        'subspesialis' => ['pcare_rujuk_subspesialis', 'Rujukan Spesialis'],
        'khusus' => ['pcare_rujuk_khusus', 'Rujukan Khusus'],
    ];

    #[Locked]
    public bool $bridgingFormOpen = false;

    #[Locked]
    public ?array $editingBridgingVisit = null;

    #[Locked]
    public ?array $pendingBridgingEdit = null;

    #[Locked]
    public ?array $bridgingParticipant = null;

    #[Locked]
    public array $referralSpecialists = [];

    #[Locked]
    public ?array $referralSpecialist = null;

    #[Locked]
    public ?array $referralSubspecialists = null;

    #[Locked]
    public ?array $referralSubspecialist = null;

    #[Locked]
    public ?array $referralFacilities = null;

    #[Locked]
    public array $dischargeStatuses = [];

    #[Locked]
    public ?string $dischargeStatusCare = null;

    #[Locked]
    public ?string $diagnosisPicker = null;

    #[Locked]
    public ?array $diagnosisReferences = null;

    #[Locked]
    public array $diagnosesRequiringTacc = [];

    public string $diagnosisSearch = '';

    #[Locked]
    public ?array $referralFacility = null;

    #[Locked]
    public ?array $referralProviders = null;

    #[Locked]
    public ?array $referralProvider = null;

    public string $referralDate = '';

    private const SPECIAL_REFERRAL_CODES = [
        'IGD' => 'ALIH RAWAT',
        'HDL' => 'HEMODIALISA',
        'JIW' => 'JIWA',
        'KLT' => 'KUSTA',
        'PAR' => 'TB-MDR',
        'KEM' => 'SARANA KEMOTERAPI',
        'RAT' => 'SARANA RADIOTERAPI',
        'HIV' => 'HIV-ODHA',
    ];

    public string $specialReferralCode = '';

    #[Locked]
    public ?array $specialReferralProviders = null;

    #[Locked]
    public ?array $specialReferralProvider = null;

    private const BLOOD_DISORDER_CODES = ['THA' => 'THALASEMIA', 'HEM' => 'HEMOFILI'];

    private const BLOOD_DISORDER_SUBSPECIALISTS = [
        3 => 'PENYAKIT DALAM',
        8 => 'HEMATOLOGI - ONKOLOGI MEDIK',
        26 => 'ANAK',
        30 => 'ANAK HEMATOLOGI ONKOLOGI',
    ];

    public string $bloodDisorderCode = '';

    public string $bloodDisorderSubspecialist = '';

    #[Locked]
    public ?array $bloodDisorderProviders = null;

    #[Locked]
    public ?array $bloodDisorderProvider = null;

    public ?string $bridgingStartDate = null;

    public ?string $bridgingEndDate = null;

    #[Locked]
    public array $bridgingPeriod = [];

    private const SECTIONS = [
        'icare' => ['Cek iCare', 'arrow-top-right-on-square'],
        'pemeriksaan' => ['Pemeriksaan', 'clipboard-document-list'],
        'diagnosa' => ['Diagnosa', 'clipboard-document-check'],
        'resep' => ['Input Resep', 'document-plus'],
        'bridging' => ['Bridging', 'link'],
    ];

    private const ANTROL_STAGES = [
        'Ambil antrean' => ['antrean_terkirim_bpjs'],
        'Panggil' => ['antrean_fktp_attendances'],
    ];

    #[Locked]
    public bool $icareChecked = false;

    private const NOTES = [
        'keluhan' => 'Subjek',
        'pemeriksaan' => 'Objek',
        'penilaian' => 'Assessment',
        'rtl' => 'Plan',
        'instruksi' => 'Instruksi',
        'evaluasi' => 'Evaluasi',
    ];

    private const VITALS = [
        'suhu_tubuh' => ['Suhu (°C)', 5],
        'tensi' => ['Tensi (mmHg)', 8],
        'berat' => ['Berat Badan (kg)', 5],
        'tinggi' => ['Tinggi Badan (cm)', 5],
        'respirasi' => ['RR (/menit)', 3],
        'nadi' => ['Nadi (/menit)', 3],
        'spo2' => ['SpO₂ (%)', 3],
        'gcs' => ['GCS (E/V/M)', 10],
        'lingkar_perut' => ['LP (cm)', 5],
    ];

    private const CONSCIOUSNESS = [
        'Compos Mentis', 'Somnolence', 'Sopor', 'Coma', 'Alert', 'Confusion',
        'Voice', 'Pain', 'Unresponsive', 'Apatis', 'Delirium',
    ];

    #[Locked]
    public string $visitNumber = '';

    #[Locked]
    public string $section = 'pemeriksaan';

    #[Locked]
    public string $tab = 'input';

    public string $examDate = '';

    public string $examTime = '';

    public bool $clockRunning = true;

    public array $notes = [];

    public array $vitals = [];

    public string $consciousness = 'Compos Mentis';

    public string $allergy = '';

    #[Locked]
    public ?string $prescriptionNumber = null;

    public array $selectedRecords = [];

    #[Locked]
    public array $pendingDeletion = [];

    #[Locked]
    public ?array $editingExamination = null;

    public bool $uncalledPatientNoticeOpen = false;

    public function boot(): void
    {
        Gate::authorize('view-khanza-cppt');
    }

    public function mount(string $visitNumber, string $section, bool $checkQueueCall = false): void
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);
        abort_if($section === 'icare' && auth()->user()->khanza_doctor_code === null, 403);

        $this->visitNumber = $visitNumber;
        $this->section = $section;
        $this->visit;

        if ($section === 'pemeriksaan' && $checkQueueCall) {
            $this->uncalledPatientNoticeOpen = $this->examinationQueueProgress['Panggil'] === false;
        }

        $now = now('Asia/Jakarta');
        $this->examDate = $now->toDateString();
        $this->examTime = $now->format('H:i:s');

        if ($section === 'resep') {
            $this->generatePrescriptionNumber(app(CpptCatalog::class));
        } elseif ($section === 'bridging') {
            $this->bridgingStartDate = $now->copy()->subYearNoOverflow()->toDateString();
            $this->bridgingEndDate = $this->examDate;
            $this->bridgingPeriod = [
                'bridgingStartDate' => $this->bridgingStartDate,
                'bridgingEndDate' => $this->bridgingEndDate,
            ];
        }
    }

    public function openPatientHistory(): void
    {
        $this->visit;
        $this->patientHistoryOpen = true;
        $this->patientHistoryVisit = $this->visitNumber;
        $this->reset(['openSoapVisit', 'soapVisitLimit', 'appliedSoapVisitLimit']);
        $this->showPatientHistoryTab('kunjungan');
        $this->modal('cppt-patient-history')->show();
    }

    public function closePatientHistory(): void
    {
        $this->patientHistoryOpen = false;
    }

    public function showPatientHistoryTab(string $tab): void
    {
        abort_unless($this->patientHistoryOpen && in_array($tab, ['kunjungan', 'soap', 'perawatan'], true), 404);
        $this->patientHistoryTab = $tab;
        $this->resetPage('patientHistoryPage');
        unset($this->patientHistory);
    }

    public function toggleSoapVisit(string $number, ReadCpptPatientHistory $history): void
    {
        abort_unless($this->patientHistoryOpen && $this->patientHistoryTab === 'soap'
            && $history->visits($this->visit->no_rkm_medis)->where('no_rawat', $number)->exists(), 404);
        $this->openSoapVisit = $this->openSoapVisit === $number ? null : $number;
        $this->patientHistoryVisit = $number;
        $this->resetPage('patientHistoryPage');
        unset($this->patientHistory);
    }

    public function applySoapVisitLimit(): void
    {
        abort_unless($this->patientHistoryOpen && $this->patientHistoryTab === 'soap', 404);
        $this->validate(['soapVisitLimit' => ['required', Rule::in([5, 10, 20, 40])]]);
        $this->appliedSoapVisitLimit = $this->soapVisitLimit;
        $this->openSoapVisit = null;
        $this->resetPage('patientHistoryPage');
        unset($this->soapVisits, $this->patientHistory);
    }

    #[Computed]
    public function patientHistorySummary(): ?object
    {
        abort_unless($this->patientHistoryOpen, 404);

        try {
            return app(ReadCpptPatientHistory::class)->visits($this->visit->no_rkm_medis)
                ->selectRaw('count(*) as total, max(tgl_registrasi) as latest_date')->first();
        } catch (QueryException) {
            return null;
        }
    }

    #[Computed]
    public function soapVisits(): ?Collection
    {
        abort_unless($this->patientHistoryOpen && $this->patientHistoryTab === 'soap', 404);
        try {
            return app(ReadCpptPatientHistory::class)->visitSummaries($this->visit->no_rkm_medis)
                ->limit($this->appliedSoapVisitLimit)->get();
        } catch (QueryException) {
            return null;
        }
    }

    #[Computed]
    public function patientHistory(): ?Paginator
    {
        abort_unless($this->patientHistoryOpen, 404);
        if ($this->patientHistoryTab === 'soap' && $this->openSoapVisit === null) {
            return null;
        }
        try {
            return app(ReadCpptPatientHistory::class)->read($this->visit->no_rkm_medis, $this->patientHistoryTab, $this->openSoapVisit ?? $this->patientHistoryVisit);
        } catch (QueryException) {
            return null;
        }
    }

    public function openExaminerPicker(): void
    {
        $this->authorizeExaminerPicker();
        $this->reset('examinerSearch');
        $this->examinerPickerOpen = true;
        $this->modal('cppt-examiner-picker')->show();
    }

    public function closeExaminerPicker(): void
    {
        $this->examinerPickerOpen = false;
    }

    #[Computed]
    public function examinerOptions(): Collection
    {
        $this->authorizeExaminerPicker();
        $term = '%'.mb_substr(trim($this->examinerSearch), 0, 100).'%';

        return DB::connection('khanza')->table('dokter')->where('status', '1')
            ->where(fn (Builder $query) => $query->where('kd_dokter', 'like', $term)->orWhere('nm_dokter', 'like', $term))
            ->orderBy('nm_dokter')->orderBy('kd_dokter')->limit(25)->get(['kd_dokter', 'nm_dokter']);
    }

    public function selectExaminer(string $code): void
    {
        $this->authorizeExaminerPicker();
        abort_unless($this->examinerPickerOpen && mb_strlen($code) <= 20, 404);
        $name = DB::connection('khanza')->table('dokter')->where('status', '1')->where('kd_dokter', $code)->value('nm_dokter');
        abort_if(blank($name), 404);
        $this->selectedExaminerName = $name;
        $this->selectedExaminerCode = $code;
        $this->closeExaminerPicker();
        $this->modal('cppt-examiner-picker')->close();
    }

    private function authorizeExaminerPicker(): void
    {
        abort_unless($this->section === 'pemeriksaan' && auth()->user()?->khanza_admin, 403);
        $this->visit;
    }

    public function showTab(string $tab): void
    {
        abort_unless(in_array($this->section, ['diagnosa', 'resep'], true) && in_array($tab, ['input', 'data'], true), 404);
        $this->tab = $tab;
        $this->reset(['selectedRecords', 'pendingDeletion']);
        $this->resetValidation('deletion');
    }

    public function startNew(): void
    {
        abort_unless($this->section === 'pemeriksaan' && $this->canSaveSection && $this->editingExamination !== null, 403);

        $now = now('Asia/Jakarta');
        $this->examDate = $now->toDateString();
        $this->examTime = $now->format('H:i:s');
        $this->reset(['editingExamination', 'clockRunning', 'notes', 'vitals', 'consciousness', 'allergy']);
        $this->resetValidation('examination');
    }

    public function confirmDeletion(): void
    {
        abort_unless($this->canSaveSection && ($this->section === 'pemeriksaan' || $this->tab === 'data'), 403);
        $this->resetValidation('deletion');
        $this->reset('pendingDeletion');

        $selection = validator(['records' => $this->selectedRecords], [
            'records' => ['required', 'array', 'list', 'max:100'],
            'records.*' => ['required', 'string', $this->section === 'resep' ? 'max:40' : 'max:19', 'distinct'],
        ]);

        if ($selection->fails()) {
            $this->addError('deletion', 'Pilih 1 sampai 100 catatan yang valid untuk dihapus.');

            return;
        }

        $this->pendingDeletion = $selection->validated()['records'];
        $this->modal('cppt-delete-records')->show();
    }

    public function cancelDeletion(): void
    {
        $this->reset('pendingDeletion');
        $this->resetValidation('deletion');
    }

    public function deleteSelected(DeleteCpptRecords $deletion): void
    {
        abort_unless($this->canSaveSection && ($this->section === 'pemeriksaan' || $this->tab === 'data') && $this->pendingDeletion !== [], 403);
        $this->resetValidation('deletion');

        try {
            $deletion->handle($this->scopedVisit(), $this->section, auth()->user()->khanza_staff_code, $this->pendingDeletion);
        } catch (QueryException) {
            $this->addError('deletion', 'Penghapusan gagal. Muat ulang daftar dan coba lagi.');

            return;
        }

        $count = count($this->pendingDeletion);
        if ($this->editingExamination !== null && in_array($this->editingExamination['date'].'|'.$this->editingExamination['time'], $this->pendingDeletion, true)) {
            $this->startNew();
        }
        $this->reset(['selectedRecords', 'pendingDeletion']);
        $this->resetPage('cpptPage');
        unset($this->examinations, $this->catalogRecords);
        $this->modal('cppt-delete-records')->close();
        Flux::toast(heading: 'Data dihapus', text: $count.' catatan CPPT terpilih sudah dihapus.', variant: 'danger');
    }

    #[Computed]
    public function canSaveSection(): bool
    {
        return Gate::allows('write-khanza-cppt') && match ($this->section) {
            'pemeriksaan' => true,
            'diagnosa', 'resep' => auth()->user()->khanza_doctor_code !== null,
            default => false,
        };
    }

    #[Computed]
    public function fields(): array
    {
        return [
            'sections' => self::SECTIONS,
            'notes' => self::NOTES,
            'vitals' => self::VITALS,
            'consciousness' => self::CONSCIOUSNESS,
        ];
    }

    private function scopedVisit(): Builder
    {
        $doctorCode = auth()->user()->khanza_doctor_code;

        return DB::connection('khanza')->table('reg_periksa as visits')
            ->where('visits.no_rawat', $this->visitNumber)
            ->where('visits.status_lanjut', 'Ralan')
            ->when($doctorCode !== null, fn (Builder $query) => $query->where('visits.kd_dokter', $doctorCode));
    }

    #[Computed]
    public function visit(): object
    {
        $query = $this->scopedVisit()
            ->leftJoin('pasien as patients', 'patients.no_rkm_medis', '=', 'visits.no_rkm_medis')
            ->select('visits.no_rkm_medis', 'visits.stts', 'visits.kd_poli', 'patients.nm_pasien');

        if ($this->section === 'bridging') {
            $query->leftJoin('poliklinik as clinics', 'clinics.kd_poli', '=', 'visits.kd_poli')
                ->addSelect('visits.tgl_registrasi', 'patients.tgl_lahir', 'patients.no_peserta', 'patients.jk', 'clinics.nm_poli');
        }
        if ($this->section === 'icare') {
            $query->addSelect('patients.no_peserta');
        }

        $visit = $query->first();

        abort_if($visit === null, 404);

        return $visit;
    }

    public function updatedExamDate(): void
    {
        if ($this->section === 'resep') {
            $this->prescriptionNumber = null;
            $this->resetValidation(['examDate', 'prescriptionNumber']);
        }
    }

    public function checkIcare(PcareClient $pcare): ?string
    {
        Gate::authorize('view-khanza-cppt');
        abort_unless($this->section === 'icare' && auth()->user()->khanza_doctor_code !== null, 403);
        $this->icareChecked = false;
        if (! $this->icareReady) {
            Flux::toast(heading: 'iCare belum dapat dibuka', text: 'Ambil antrean dan Panggil harus sudah tercatat.', variant: 'danger');

            return null;
        }

        $record = $this->scopedVisit()
            ->join('pasien as patients', 'patients.no_rkm_medis', '=', 'visits.no_rkm_medis')
            ->join('dokter as doctor', 'doctor.kd_dokter', '=', 'visits.kd_dokter')
            ->first(['patients.no_peserta', 'doctor.user_key', 'doctor.pass_icare']);
        abort_if($record === null, 404);

        $card = trim((string) $record->no_peserta);
        $username = trim((string) $record->user_key);
        $password = (string) $record->pass_icare;
        if (! preg_match('/\A[0-9]{13}\z/', $card) || blank($username) || blank($password)) {
            Flux::toast(heading: 'iCare belum dapat dibuka', text: 'Periksa nomor peserta JKN dan kredensial iCare dokter.', variant: 'danger');

            return null;
        }

        try {
            $url = $pcare->icareHistory($card, $username, $password);
        } catch (ValidationException $exception) {
            Flux::toast(heading: 'iCare belum dapat dibuka', text: $exception->validator->errors()->first(), variant: 'danger');

            return null;
        }
        if ($url === null) {
            Flux::toast(heading: 'iCare belum dapat dibuka', text: 'Periksa hasil permintaan di Log Bridging.', variant: 'danger');
        }
        $this->icareChecked = $url !== null;

        return $url;
    }

    public function openBridgingForm(PcareClient $pcare): void
    {
        abort_unless($this->section === 'bridging', 404);
        if ($this->bridgingFormOpen) {
            $this->modal('cppt-bridging-data')->close();
        }
        $this->closeBridgingForm();
        $number = trim((string) $this->visit->no_peserta);
        if (! preg_match('/^[0-9]{13}$/D', $number)) {
            Flux::toast(heading: 'Data Bridging belum dapat dibuka', text: 'No. Peserta pasien belum tersedia atau bukan 13 digit.', variant: 'danger');

            return;
        }

        try {
            $participant = $pcare->bridgingParticipant($number);
        } catch (Throwable) {
            Flux::toast(heading: 'Data Bridging belum dapat dibuka', text: 'Pengecekan peserta PCare gagal. Silakan coba lagi atau periksa Log Bridging.', variant: 'danger');

            return;
        }

        if ($participant === null) {
            Flux::toast(heading: 'Data Bridging belum dapat dibuka', text: 'Data peserta yang cocok tidak ditemukan di PCare.', variant: 'danger');

            return;
        }

        $this->bridgingParticipant = $participant;
        $this->bridgingFormOpen = true;
        $this->referralDate = $this->examDate;
        $this->referralFacility = ['code' => '9', 'name' => 'AMBULAN'];
        $this->modal('cppt-bridging-data')->show();
    }

    public function openBridgingEdit(string $type, string $visitNumber): void
    {
        abort_unless($this->canSavePcareBridging, 403);
        abort_unless($this->section === 'bridging' && isset(self::PCARE_HISTORY[$type]) && mb_strlen($visitNumber) <= 17, 404);
        $record = $this->editableBridgingRecord($type, $visitNumber);
        if ($record === null || ! PcareClient::validBridgingIdentifier('noKunjungan', (string) $record->noKunjungan)
            || ! preg_match('/^[0-9]{13}$/D', (string) ($record->noKartu ?? ''))) {
            $this->toastBridgingFailure('Riwayat ini tidak memiliki data kunjungan dan kartu PCare yang valid.');

            return;
        }

        $this->closeBridgingForm();
        $referral = match ($type) {
            'khusus' => isset(self::BLOOD_DISORDER_CODES[$record->kdKhusus ?? '']) ? 'thalassemia-hemofilia' : 'khusus',
            'subspesialis' => 'subspesialis',
            default => null,
        };
        $this->editingBridgingVisit = [
            'type' => $type, 'visit' => $visitNumber, 'number' => $record->noKunjungan, 'referral' => $referral,
        ];
        $this->bridgingParticipant = ['card' => (string) $record->noKartu];
        $this->referralDate = (string) ($record->tglEstRujuk ?? '');
        if ($referral === null) {
            $this->referralDate = max($this->examDate, (string) $record->tglDaftar);
            $this->referralFacility = ['code' => '9', 'name' => 'AMBULAN'];
        }
        if ($referral === 'subspesialis') {
            $this->referralSubspecialist = ['code' => (string) $record->kdSubSpesialis, 'name' => (string) $record->nmSubSpesialis];
            $this->referralFacility = filled($record->kdSarana ?? null)
                ? ['code' => (string) $record->kdSarana, 'name' => (string) $record->nmSarana] : null;
            $this->referralProvider = [
                'code' => (string) $record->kdPPK, 'name' => (string) $record->nmPPK, 'schedule' => (string) ($record->jadwalFaskes ?? ''),
            ];
        } elseif ($referral !== null) {
            $provider = ['code' => (string) $record->kdPPK, 'name' => (string) $record->NmPPKRujukanKhusus];
            if ($referral === 'thalassemia-hemofilia') {
                $this->bloodDisorderCode = (string) $record->kdKhusus;
                $this->bloodDisorderSubspecialist = (string) $record->kdSubSpesialis;
                $this->bloodDisorderProvider = $provider;
            } else {
                $this->specialReferralCode = (string) $record->kdKhusus;
                $this->specialReferralProvider = $provider;
            }
        }
        $this->bridgingFormOpen = true;
        unset($this->bridgingPrefill);
        $this->modal('cppt-bridging-data')->show();
    }

    private function editableBridgingRecord(string $type, string $visitNumber): ?object
    {
        $doctor = auth()->user()->khanza_doctor_code;
        try {
            $query = DB::connection('khanza')->table(self::PCARE_HISTORY[$type][0].' as history')
                ->join('reg_periksa as registered', 'registered.no_rawat', '=', 'history.no_rawat')
                ->where('history.no_rawat', $visitNumber)->where('history.no_rkm_medis', $this->visit->no_rkm_medis)
                ->whereColumn('registered.no_rkm_medis', 'history.no_rkm_medis')
                ->where('registered.status_lanjut', 'Ralan')->where('registered.stts', '<>', 'Batal')
                ->when($doctor !== null, fn (Builder $query) => $query->where('registered.kd_dokter', $doctor))
                ->select('history.*');

            return $this->selectBridgingCareType($query, 'history.no_rawat')->first();
        } catch (QueryException) {
            return null;
        }
    }

    public function closeBridgingForm(): void
    {
        $this->cancelPcareBridgingEdit();
        $this->closeDiagnosisPicker();
        $this->reset('diagnosesRequiringTacc');
        $this->bridgingFormOpen = false;
        $this->reset(['editingBridgingVisit', 'bridgingParticipant', 'referralSpecialists',
            'referralSpecialist', 'referralSubspecialists', 'referralSubspecialist',
            'referralFacilities', 'referralFacility', 'referralProvider', 'referralProviders', 'referralDate', 'dischargeStatuses', 'dischargeStatusCare',
            'specialReferralCode', 'specialReferralProviders', 'specialReferralProvider',
            'bloodDisorderCode', 'bloodDisorderSubspecialist', 'bloodDisorderProviders', 'bloodDisorderProvider']);
        $this->resetValidation(['referralReference', 'referralFacility', 'referralProvider', 'referralDate', 'specialReferralProvider', 'bloodDisorderProvider']);
        unset($this->bridgingPrefill);
    }

    #[Computed]
    public function canSavePcareBridging(): bool
    {
        return auth()->user()?->khanza_admin || Gate::allows('write-khanza-cppt');
    }

    public function savePcareBridging(array $input, bool $withVisit, ?string $referral, string $tacc, string $reason, SavePcareBridging $writer): void
    {
        abort_if($this->editingBridgingVisit !== null, 409);
        $this->persistPcareBridging($input, $withVisit, $referral, $tacc, $reason, $writer);
    }

    public function preparePcareBridgingEdit(array $input, string $tacc, string $reason, ?string $referral = null): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && $this->editingBridgingVisit !== null, 404);
        abort_unless($this->canSavePcareBridging, 403);

        $referral ??= $this->editingBridgingVisit['referral'];
        if ($referral === '') {
            $this->toastBridgingFailure('Pilih jenis rujukan terlebih dahulu.');

            return;
        }
        $this->pendingBridgingEdit = ['input' => $input, 'tacc' => $tacc, 'reason' => $reason, 'referral' => $referral];
        $this->modal('cppt-bridging-edit-confirmation')->show();
    }

    public function cancelPcareBridgingEdit(): void
    {
        if ($this->pendingBridgingEdit !== null) {
            $this->pendingBridgingEdit = null;
            $this->modal('cppt-bridging-edit-confirmation')->close();
        }
    }

    public function confirmPcareBridgingEdit(SavePcareBridging $writer): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && $this->editingBridgingVisit !== null
            && $this->pendingBridgingEdit !== null, 404);
        abort_unless($this->canSavePcareBridging, 403);

        ['input' => $input, 'tacc' => $tacc, 'reason' => $reason, 'referral' => $referral] = $this->pendingBridgingEdit;
        $this->cancelPcareBridgingEdit();
        $this->persistPcareBridging($input, true, $referral, $tacc, $reason, $writer);
    }

    private function persistPcareBridging(array $input, bool $withVisit, ?string $referral, string $tacc, string $reason, SavePcareBridging $writer): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen, 404);
        abort_unless($this->canSavePcareBridging, 403);
        $visit = $this->visit;
        $edit = $this->editingBridgingVisit;
        if ($edit === null && $visit->stts === 'Batal') {
            $this->toastBridgingFailure('Registrasi yang dibatalkan tidak dapat dikirim ke PCare.');

            return;
        }
        $card = (string) ($this->bridgingParticipant['card'] ?? '');
        if ($card === '' || ($edit === null && $card !== trim((string) $visit->no_peserta))) {
            $this->toastBridgingFailure('Nomor kartu belum terverifikasi atau sudah berubah. Buka ulang Data Bridging.');

            return;
        }
        $record = null;
        if ($edit !== null) {
            $record = $this->editableBridgingRecord($edit['type'], $edit['visit']);
            if ($record === null || $record->noKunjungan !== $edit['number'] || (string) $record->noKartu !== $card
                || ! $withVisit || ($edit['referral'] !== null && $referral !== $edit['referral'])) {
                $this->toastBridgingFailure('Data riwayat atau jenis rujukan berubah. Buka ulang modal edit.');

                return;
            }
        }
        if ($withVisit && ! in_array($tacc, ['', '-1', '1', '2', '3', '4'], true) && ! ($edit !== null && $tacc === '0')) {
            $this->toastBridgingFailure('Pilihan TACC tidak valid.');

            return;
        }
        if ($withVisit && $referral === 'subspesialis' && in_array($tacc, ['', '-1', '0'], true)) {
            try {
                $requiresTacc = $this->requiresReferralTacc($input, $edit !== null && $edit['referral'] === null);
            } catch (Throwable) {
                $this->toastBridgingFailure('Referensi diagnosa PCare belum dapat diperiksa. Coba lagi sebelum mengirim rujukan.');

                return;
            }
            if ($requiresTacc) {
                $this->toastBridgingFailure('Diagnosa pasien membutuhkan TACC.');

                return;
            }
        }
        $prefill = $this->bridgingPrefill;
        $careCode = $edit === null ? ($input['kdTkp'] ?? null) : $prefill['careCode'];
        $subspecialist = $referral === 'subspesialis' ? $this->referralSubspecialist : null;
        $kind = null;
        if ($referral === 'khusus' && isset(self::SPECIAL_REFERRAL_CODES[$this->specialReferralCode])) {
            $kind = ['code' => $this->specialReferralCode, 'name' => self::SPECIAL_REFERRAL_CODES[$this->specialReferralCode]];
        } elseif ($referral === 'thalassemia-hemofilia' && isset(self::BLOOD_DISORDER_CODES[$this->bloodDisorderCode])) {
            $kind = ['code' => $this->bloodDisorderCode, 'name' => self::BLOOD_DISORDER_CODES[$this->bloodDisorderCode]];
            if (isset(self::BLOOD_DISORDER_SUBSPECIALISTS[$this->bloodDisorderSubspecialist])) {
                $subspecialist = ['code' => $this->bloodDisorderSubspecialist, 'name' => self::BLOOD_DISORDER_SUBSPECIALISTS[$this->bloodDisorderSubspecialist]];
            }
        }
        try {
            $result = $writer->submit($input, [
            'identity' => ['no_rawat' => $edit['visit'] ?? $this->visitNumber, 'no_rkm_medis' => $visit->no_rkm_medis, 'nm_pasien' => $visit->nm_pasien],
            'card' => $card,
            'provider' => (string) ($this->bridgingParticipant['provider'] ?? ''),
            'poliCode' => $prefill['poli']->kd_poli_pcare ?? '',
            'poliName' => $prefill['poli']->nm_poli_pcare ?? '',
            'complaint' => $prefill['fullComplaint'],
            'dischargeStatus' => $this->dischargeStatusCare === $careCode
                ? collect($this->dischargeStatuses)->firstWhere('code', $input['kode-status-pulang'] ?? null) : null,
            'referralDate' => $this->referralDate,
            'kind' => $kind,
            'subspecialist' => $subspecialist,
            'facility' => $this->referralFacility,
            'destination' => match ($referral) {
                'subspesialis' => $this->referralProvider, 'khusus' => $this->specialReferralProvider,
                'thalassemia-hemofilia' => $this->bloodDisorderProvider, default => null,
            },
            ], $withVisit, $referral, $tacc === '' ? -1 : (int) $tacc, $reason, $record === null ? null : [
                'table' => self::PCARE_HISTORY[$edit['type']][0], 'number' => $edit['number'], 'date' => $record->tglDaftar,
                'statusCode' => $record->kdStatusPulang ?? null, 'statusName' => $record->nmStatusPulang ?? null,
                'careCode' => $careCode,
            ]);
        } catch (ValidationException $failure) {
            $this->toastBridgingFailure($failure->validator->errors()->first());

            return;
        }
        unset($this->bridgingHistory, $this->bridgingProgress);
        $this->resetPage('bridgingPage');
        $this->modal('cppt-bridging-data')->close();
        $this->closeBridgingForm();
        Flux::toast(text: $result, variant: 'success');
    }

    private function toastBridgingFailure(string $message): void
    {
        Flux::toast(heading: 'Bridging belum tersimpan', text: $message, variant: 'danger');
    }

    private function requiresReferralTacc(array $input, bool $checkPcare): bool
    {
        foreach (['kode-diagnosa-1', 'kode-diagnosa-2', 'kode-diagnosa-3'] as $field) {
            $code = $input[$field] ?? null;
            if (! is_string($code) || blank($code) || mb_strlen(trim($code)) > 10) {
                continue;
            }
            $code = trim($code);
            if (strcasecmp($code, $this->diagnosesRequiringTacc[$field] ?? '') === 0) {
                return true;
            }
            if ($checkPcare) {
                foreach (app(PcareClient::class)->diagnosisReferences($code) as $diagnosis) {
                    if (strcasecmp($diagnosis['code'], $code) === 0 && ($diagnosis['nonSpesialis'] ?? null) === true) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function loadReferralSpecialists(PcareClient $pcare): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen, 404);
        $this->resetValidation('referralReference');
        try {
            $this->referralSpecialists = $pcare->specialistReferences();
        } catch (Throwable) {
            $this->addError('referralReference', 'Referensi spesialis belum dapat diambil dari PCare.');
        }
    }

    public function chooseReferralSpecialist(int $index, PcareClient $pcare): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && isset($this->referralSpecialists[$index]), 404);
        $this->resetValidation('referralReference');
        $this->referralSpecialist = $this->referralSpecialists[$index];
        $this->referralSubspecialists = null;
        try {
            $this->referralSubspecialists = $pcare->subspecialistReferences($this->referralSpecialist['code']);
        } catch (Throwable) {
            $this->addError('referralReference', 'Referensi subspesialis belum dapat diambil dari PCare. Pilih ulang spesialis untuk mencoba lagi.');
        }
    }

    public function chooseReferralSubspecialist(int $index): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && isset($this->referralSubspecialists[$index]), 404);
        if ($this->referralSubspecialist !== $this->referralSubspecialists[$index]) {
            $this->reset(['referralProvider', 'referralProviders']);
        }
        $this->referralSubspecialist = $this->referralSubspecialists[$index];
        $this->modal('cppt-referral-picker')->close();
    }

    public function loadReferralFacilities(PcareClient $pcare): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen, 404);
        $this->resetValidation('referralFacility');
        try {
            $this->referralFacilities = $pcare->facilityReferences();
        } catch (Throwable) {
            $this->addError('referralFacility', 'Referensi sarana belum dapat diambil dari PCare.');
        }
    }

    public function openDischargeStatuses(string $care, PcareClient $pcare): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && $this->canSavePcareBridging, 403);
        abort_unless(in_array($care, ['10', '20', '50'], true), 422);
        $this->resetValidation('dischargeStatus');
        $this->dischargeStatuses = [];
        $this->dischargeStatusCare = $care;
        try {
            $this->dischargeStatuses = $pcare->dischargeStatusReferences($care === '20');
        } catch (Throwable) {
            $this->addError('dischargeStatus', 'Referensi status pulang belum dapat diambil dari PCare.');
        }

        $this->modal('cppt-referral-discharge')->show();
    }

    public function chooseDischargeStatus(int $index): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && $this->canSavePcareBridging
            && isset($this->dischargeStatuses[$index]), 403);

        $this->dispatch('cppt-discharge-status-selected', status: $this->dischargeStatuses[$index]);
        $this->modal('cppt-referral-discharge')->close();
    }

    public function openDiagnosisPicker(string $slot): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && $this->canSavePcareBridging, 403);
        abort_unless(in_array($slot, ['Diagnosa 1', 'Diagnosa 2', 'Diagnosa 3'], true), 422);
        $this->closeDiagnosisPicker();
        $this->diagnosisPicker = $slot;
        $this->modal('cppt-diagnosis-picker')->show();
    }

    public function updatedDiagnosisSearch(): void
    {
        $this->diagnosisReferences = null;
        $this->resetValidation('diagnosisSearch');
        if ($this->diagnosisPicker === null || trim($this->diagnosisSearch) === '') {
            return;
        }

        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && $this->canSavePcareBridging, 403);
        $query = trim($this->validate(['diagnosisSearch' => ['required', 'string', 'max:100']])['diagnosisSearch']);
        try {
            $this->diagnosisReferences = app(PcareClient::class)->diagnosisReferences($query);
        } catch (Throwable) {
            $this->addError('diagnosisSearch', 'Referensi diagnosa belum dapat diambil dari PCare.');
        }
    }

    public function chooseDiagnosisReference(int $index): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && $this->canSavePcareBridging
            && $this->diagnosisPicker !== null && isset($this->diagnosisReferences[$index]), 403);

        $diagnosis = $this->diagnosisReferences[$index];
        $field = 'kode-'.Str::slug($this->diagnosisPicker);
        if (($diagnosis['nonSpesialis'] ?? null) === true) {
            $this->diagnosesRequiringTacc[$field] = $diagnosis['code'];
        } else {
            unset($this->diagnosesRequiringTacc[$field]);
        }

        $this->dispatch('cppt-diagnosis-selected', slot: $this->diagnosisPicker, diagnosis: $diagnosis);
        $this->modal('cppt-diagnosis-picker')->close();
        $this->closeDiagnosisPicker();
    }

    public function closeDiagnosisPicker(): void
    {
        $this->reset(['diagnosisPicker', 'diagnosisReferences', 'diagnosisSearch']);
        $this->resetValidation('diagnosisSearch');
    }

    public function chooseReferralFacility(int $index): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && isset($this->referralFacilities[$index]), 404);
        if ($this->referralFacility !== $this->referralFacilities[$index]) {
            $this->reset(['referralProvider', 'referralProviders']);
        }
        $this->referralFacility = $this->referralFacilities[$index];
        $this->modal('cppt-referral-facility')->close();
    }

    public function updatedReferralDate(): void
    {
        $this->reset(['referralProvider', 'referralProviders', 'specialReferralProviders', 'specialReferralProvider',
            'bloodDisorderProviders', 'bloodDisorderProvider']);
        $this->resetValidation(['referralDate', 'referralProvider', 'specialReferralProvider', 'bloodDisorderProvider']);
    }

    public function loadReferralProviders(PcareClient $pcare): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen, 404);
        $this->resetValidation(['referralProvider', 'referralDate']);
        $this->referralProviders = null;
        if ($this->referralSubspecialist === null || $this->referralFacility === null) {
            $this->addError('referralProvider', 'Pilih subspesialis dan sarana di form rujukan terlebih dahulu.');

            return;
        }
        $this->validate(['referralDate' => ['required', 'date_format:Y-m-d']], [
            'referralDate.required' => 'Isi tanggal estimasi rujuk.',
            'referralDate.date_format' => 'Tanggal estimasi rujuk tidak valid.',
        ]);
        try {
            $this->referralProviders = $pcare->referralProviderReferences(
                $this->referralSubspecialist['code'],
                $this->referralFacility['code'],
                (new DateTimeImmutable($this->referralDate))->format('d-m-Y'),
            );
        } catch (Throwable) {
            $this->addError('referralProvider', 'PPK rujukan belum dapat diambil dari PCare.');
        }
    }

    public function chooseReferralProvider(int $index): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && isset($this->referralProviders[$index]), 404);
        $this->referralProvider = $this->referralProviders[$index];
        $this->modal('cppt-referral-provider')->close();
    }

    #[Computed]
    public function specialReferralOptions(): array
    {
        return self::SPECIAL_REFERRAL_CODES;
    }

    #[Computed]
    public function bloodDisorderOptions(): array
    {
        return self::BLOOD_DISORDER_CODES;
    }

    #[Computed]
    public function bloodDisorderSubspecialistOptions(): array
    {
        return self::BLOOD_DISORDER_SUBSPECIALISTS;
    }

    public function updatedBloodDisorderCode(): void
    {
        $this->updatedBloodDisorderSubspecialist();
    }

    public function updatedBloodDisorderSubspecialist(): void
    {
        $this->reset(['bloodDisorderProviders', 'bloodDisorderProvider']);
        $this->resetValidation('bloodDisorderProvider');
    }

    public function updatedSpecialReferralCode(): void
    {
        $this->reset(['specialReferralProviders', 'specialReferralProvider']);
        $this->resetValidation('specialReferralProvider');
    }

    public function loadSpecialReferralProviders(PcareClient $pcare, bool $bloodDisorder = false): void
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen, 404);
        $error = $bloodDisorder ? 'bloodDisorderProvider' : 'specialReferralProvider';
        $results = $bloodDisorder ? 'bloodDisorderProviders' : 'specialReferralProviders';
        $this->resetValidation([$error, 'referralDate']);
        $this->{$results} = null;
        $code = $bloodDisorder ? $this->bloodDisorderCode : $this->specialReferralCode;
        $options = $bloodDisorder ? self::BLOOD_DISORDER_CODES : self::SPECIAL_REFERRAL_CODES;
        if (! isset($options[$code])) {
            $this->addError($error, 'Pilih kode khusus terlebih dahulu.');

            return;
        }
        if ($bloodDisorder && ! isset(self::BLOOD_DISORDER_SUBSPECIALISTS[$this->bloodDisorderSubspecialist])) {
            $this->addError($error, 'Pilih subspesialis terlebih dahulu.');

            return;
        }
        $card = $this->bridgingParticipant['card'] ?? '';
        if (! preg_match('/^[0-9]{13}$/D', $card)) {
            $this->addError($error, 'Nomor kartu peserta belum terverifikasi di PCare.');

            return;
        }
        $this->validate(['referralDate' => ['required', 'date_format:Y-m-d']], [
            'referralDate.required' => 'Isi tanggal estimasi rujuk.',
            'referralDate.date_format' => 'Tanggal estimasi rujuk tidak valid.',
        ]);
        try {
            $date = (new DateTimeImmutable($this->referralDate))->format('d-m-Y');
            $this->{$results} = $bloodDisorder
                ? $pcare->bloodDisorderReferralProviderReferences($code, $this->bloodDisorderSubspecialist, $card, $date)
                : $pcare->specialReferralProviderReferences($code, $card, $date);
        } catch (Throwable) {
            $this->addError($error, 'PPK rujukan khusus belum dapat diambil dari PCare.');
        }
    }

    public function chooseSpecialReferralProvider(int $index, bool $bloodDisorder = false): void
    {
        $providers = $bloodDisorder ? $this->bloodDisorderProviders : $this->specialReferralProviders;
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen && isset($providers[$index]), 404);
        $provider = $providers[$index];
        $selection = $bloodDisorder ? 'bloodDisorderProvider' : 'specialReferralProvider';
        $this->{$selection} = ['code' => $provider['code'], 'name' => $provider['name']];
        $this->modal($bloodDisorder ? 'cppt-referral-blood-disorder' : 'cppt-referral-special')->close();
    }

    #[Computed]
    public function bridgingPrefill(): array
    {
        abort_unless($this->section === 'bridging' && $this->bridgingFormOpen, 404);
        if ($this->editingBridgingVisit !== null) {
            return $this->historicalBridgingPrefill($this->editableBridgingRecord(
                $this->editingBridgingVisit['type'], $this->editingBridgingVisit['visit'],
            ));
        }
        $db = DB::connection('khanza');
        $poli = $db->table('maping_poliklinik_pcare')->where('kd_poli_rs', $this->visit->kd_poli)
            ->first(['kd_poli_pcare', 'nm_poli_pcare']);
        $exam = $db->table('pemeriksaan_ralan')->where('no_rawat', $this->visitNumber)
            ->orderByDesc('tgl_perawatan')->orderByDesc('jam_rawat')
            ->first(['keluhan', 'pemeriksaan', 'rtl', 'kesadaran', 'nip', 'tensi', 'tinggi', 'lingkar_perut',
                'berat', 'respirasi', 'nadi', 'suhu_tubuh']);
        $medic = filled($exam->nip ?? null)
            ? $db->table('maping_dokter_pcare')->where('kd_dokter', $exam->nip)->first(['kd_dokter_pcare', 'nm_dokter_pcare'])
            : null;
        preg_match('/^\s*(\d+)\s*\/\s*(\d+)\s*(?:mmHg)?\s*$/iD', (string) ($exam->tensi ?? ''), $pressure);
        $awareness = trim((string) ($exam->kesadaran ?? ''));
        $diagnoses = $this->outpatientDiagnoses()->orderBy('diagnosis.kd_penyakit')->limit(3)
            ->get(['diagnosis.kd_penyakit', 'master.nm_penyakit']);

        return [
            'poli' => $poli,
            'complaint' => Str::limit(Str::squish((string) ($exam->keluhan ?? '')), 90),
            'fullComplaint' => trim((string) ($exam->keluhan ?? '')),
            'anamnesis' => $exam->pemeriksaan ?? '',
            'vitals' => [
                'TB' => $exam->tinggi ?? '', 'LP' => $exam->lingkar_perut ?? '', 'BB' => $exam->berat ?? '',
                'Sistole' => $pressure[1] ?? '', 'Diastole' => $pressure[2] ?? '',
                'Respiratory Rate' => $exam->respirasi ?? '', 'Heart Rate' => $exam->nadi ?? '', 'Suhu' => $exam->suhu_tubuh ?? '',
            ],
            'visitFields' => [
                'Kesadaran' => [match ($awareness) {
                    'Compos Mentis' => '01', 'Somnolence' => '02', 'Sopor' => '03', 'Coma' => '04', default => '',
                }, $awareness],
                'Terapi Obat' => [null, $exam->rtl ?? ''],
                'Terapi Non Obat' => [null, 'Tidak Ada'],
                'BMHP' => [null, 'Tidak Ada'],
                'Alergi Makanan' => ['00', 'Tidak Ada'],
                'Alergi Udara' => ['00', 'Tidak Ada'],
                'Alergi Obat' => ['00', 'Tidak Ada'],
                'Tenaga Medis' => [$medic->kd_dokter_pcare ?? '', $medic->nm_dokter_pcare ?? ''],
                'Diagnosa 1' => [$diagnoses[0]->kd_penyakit ?? '', $diagnoses[0]->nm_penyakit ?? ''],
                'Diagnosa 2' => [$diagnoses[1]->kd_penyakit ?? '', $diagnoses[1]->nm_penyakit ?? ''],
                'Diagnosa 3' => [$diagnoses[2]->kd_penyakit ?? '', $diagnoses[2]->nm_penyakit ?? ''],
                'Status Pulang' => ['3', 'Berobat Jalan'],
                'Prognosa' => ['01', 'Sanam (Sembuh)'],
            ],
        ];
    }

    private function historicalBridgingPrefill(?object $record): array
    {
        $complaint = (string) ($record->keluhan ?? '');
        preg_match('/^(10|20|50)\b/', trim((string) ($record->care_type ?? '')), $care);

        return [
            'poli' => (object) ['kd_poli_pcare' => $record->kdPoli ?? '', 'nm_poli_pcare' => $record->nmPoli ?? ''],
            'complaint' => Str::limit(Str::squish($complaint), 90),
            'fullComplaint' => $complaint,
            'anamnesis' => $record->anamnesa ?? '',
            'registrationDate' => $record->tglDaftar ?? '',
            'careCode' => $care[1] ?? '10',
            'dischargeDate' => $record->tglPulang ?? '',
            'referral' => $this->editingBridgingVisit['referral'],
            'taccCode' => (string) ($record->kdTACC ?? '-1'),
            'taccReason' => (string) ($record->alasanTACC ?? ''),
            'referralNote' => (string) ($record->catatan ?? ''),
            'vitals' => [
                'TB' => $record->tinggiBadan ?? '', 'LP' => $record->lingkarPerut ?? $record->lingkar_perut ?? '',
                'BB' => $record->beratBadan ?? '', 'Sistole' => $record->sistole ?? '', 'Diastole' => $record->diastole ?? '',
                'Respiratory Rate' => $record->respRate ?? '', 'Heart Rate' => $record->heartRate ?? '', 'Suhu' => $record->suhu ?? '',
            ],
            'visitFields' => [
                'Kesadaran' => [$record->kdSadar ?? '', $record->nmSadar ?? ''],
                'Terapi Obat' => [null, $record->terapiObat ?? $record->terapi ?? ''],
                'Terapi Non Obat' => [null, $record->terapiNonObat ?? $record->terapi_non_obat ?? ''],
                'BMHP' => [null, $record->bmhp ?? ''],
                'Alergi Makanan' => [$record->KdAlergiMakanan ?? '', $record->NmAlergiMakanan ?? ''],
                'Alergi Udara' => [$record->KdAlergiUdara ?? '', $record->NmAlergiUdara ?? ''],
                'Alergi Obat' => [$record->KdAlergiObat ?? '', $record->NmAlergiObat ?? ''],
                'Tenaga Medis' => [$record->kdDokter ?? '', $record->nmDokter ?? ''],
                'Diagnosa 1' => [$record->kdDiag1 ?? '', $record->nmDiag1 ?? ''],
                'Diagnosa 2' => [$record->kdDiag2 ?? '', $record->nmDiag2 ?? ''],
                'Diagnosa 3' => [$record->kdDiag3 ?? '', $record->nmDiag3 ?? ''],
                'Status Pulang' => [$record->kdStatusPulang ?? '', $record->nmStatusPulang ?? ''],
                'Prognosa' => [$record->KdPrognosa ?? '', $record->NmPrognosa ?? ''],
            ],
        ];
    }

    public function filterBridgingHistory(): void
    {
        abort_unless($this->section === 'bridging', 404);
        $endRules = ['nullable', 'date_format:Y-m-d'];
        if (filled($this->bridgingStartDate)) {
            $endRules[] = 'after_or_equal:bridgingStartDate';
        }
        $this->bridgingPeriod = $this->validate([
            'bridgingStartDate' => ['nullable', 'date_format:Y-m-d'],
            'bridgingEndDate' => $endRules,
        ], [
            'bridgingEndDate.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
        ], ['bridgingStartDate' => 'tanggal awal', 'bridgingEndDate' => 'tanggal akhir']);
        $this->resetPage('bridgingPage');
        unset($this->bridgingHistory);
    }

    #[Computed]
    public function bridgingProgress(): array
    {
        abort_unless($this->section === 'bridging', 404);
        $this->visit;

        $stages = self::ANTROL_STAGES + [
            'Pendaftaran' => ['pcare_pendaftaran'],
            'Pelayanan' => array_column(self::PCARE_HISTORY, 0),
        ];

        return array_map(fn (array $tables): ?bool => $this->hasBridgingStage($tables), $stages);
    }

    #[Computed]
    public function examinationQueueProgress(): array
    {
        abort_unless($this->section === 'pemeriksaan', 404);
        $this->visit;

        return array_map(fn (array $tables): ?bool => $this->hasBridgingStage($tables), self::ANTROL_STAGES);
    }

    #[Computed]
    public function icarePrerequisites(): array
    {
        abort_unless($this->section === 'icare' && auth()->user()->khanza_doctor_code !== null, 403);
        $this->visit;

        return array_map(fn (array $tables): ?bool => $this->hasBridgingStage($tables), self::ANTROL_STAGES);
    }

    #[Computed]
    public function icareReady(): bool
    {
        return $this->icarePrerequisites === ['Ambil antrean' => true, 'Panggil' => true];
    }

    /** @param list<string> $tables */
    private function hasBridgingStage(array $tables): ?bool
    {
        $db = DB::connection('khanza');
        $unavailable = false;
        foreach ($tables as $table) {
            try {
                if ($db->table($table)->where('no_rawat', $this->visitNumber)->exists()) {
                    return true;
                }
            } catch (QueryException) {
                $unavailable = true;
            }
        }

        return $unavailable ? null : false;
    }

    #[Computed]
    public function bridgingHistory(): ?Paginator
    {
        abort_unless($this->section === 'bridging', 404);
        $rm = $this->visit->no_rkm_medis;
        $db = DB::connection('khanza');
        $history = null;
        $start = $this->bridgingPeriod['bridgingStartDate'] ?? null;
        $end = $this->bridgingPeriod['bridgingEndDate'] ?? null;
        $details = [
            'doctor' => ['nmDokter'], 'complaint' => ['keluhan'], 'sent_status' => ['status'],
            'facility' => ['nmPPK', 'NmPPKRujukanKhusus', 'kdPPK'], 'referral_date' => ['tglEstRujuk'],
            'specialty' => ['nmSubSpesialis', 'nmKhusus'], 'tacc' => ['nmTACC'],
            'tacc_reason' => ['alasanTACC'], 'referral_note' => ['catatan'],
        ];

        try {
            $schema = $db->getSchemaBuilder();
            $grammar = $db->getQueryGrammar();
            foreach (self::PCARE_HISTORY as $type => [$table, $label]) {
                $columns = $schema->getColumnListing($table);
                $query = $db->table($table)->where('no_rkm_medis', $rm)
                    ->when($start, fn (Builder $query) => $query->where('tglDaftar', '>=', $start))
                    ->when($end, fn (Builder $query) => $query->where('tglDaftar', '<=', $end))
                    ->select('no_rawat', 'noKunjungan', 'tglDaftar', 'nmPoli')
                    ->selectRaw('? as record_type, ? as type_label', [$type, $label]);
                foreach ($details as $alias => $candidates) {
                    $available = array_map($grammar->wrap(...), array_intersect($candidates, $columns));
                    $expression = match (count($available)) {
                        0 => 'null',
                        1 => reset($available),
                        default => 'coalesce('.implode(', ', $available).')',
                    };
                    $query->selectRaw($expression.' as '.$grammar->wrap($alias));
                }
                $history = $history === null ? $query : $history->unionAll($query);
            }

            $today = \Carbon\CarbonImmutable::today('Asia/Jakarta');

            $query = $db->query()->fromSub($history, 'pcare_history')->select('pcare_history.*');

            return $this->selectBridgingCareType($query, 'pcare_history.no_rawat')
                ->orderByDesc('tglDaftar')->orderByDesc('no_rawat')->orderBy('record_type')
                ->simplePaginate(20, ['*'], 'bridgingPage')
                ->through(function (object $record) use ($today): object {
                    if ($record->record_type === 'subspesialis'
                        && validator(['date' => $record->tglDaftar], ['date' => 'required|date_format:Y-m-d'])->passes()) {
                        $issued = \Carbon\CarbonImmutable::parse($record->tglDaftar, 'Asia/Jakarta')->startOfDay();
                        $expires = $issued->addDays(90);
                        $record->referral_expiry = $expires->format('d/m/Y');
                        $record->referral_status = match (true) {
                            $today->lt($issued) => 'Belum aktif',
                            $today->gte($expires) => 'Kedaluwarsa',
                            default => (int) $today->diffInDays($expires).' hari tersisa',
                        };
                        $record->referral_active = $today->gte($issued) && $today->lt($expires);
                    }

                    return $record;
                });
        } catch (QueryException) {
            return null;
        }
    }

    private function selectBridgingCareType(Builder $query, string $visitColumn): Builder
    {
        $db = $query->getConnection();
        if (! $db->getSchemaBuilder()->hasColumn('pcare_pendaftaran', 'kdTkp')) {
            return $query->selectRaw('NULL as care_type');
        }

        return $query->addSelect(['care_type' => $db->table('pcare_pendaftaran')
            ->select('kdTkp')->whereColumn('no_rawat', $visitColumn)->limit(1)]);
    }

    public function generatePrescriptionNumber(CpptCatalog $catalog): void
    {
        abort_unless($this->section === 'resep', 404);
        $this->prescriptionNumber = null;
        $this->resetValidation('prescriptionNumber');
        $this->validateOnly('examDate', [
            'examDate' => ['required', 'date_format:Y-m-d'],
        ], attributes: ['examDate' => 'Tanggal']);

        try {
            $this->prescriptionNumber = $catalog->nextPrescriptionNumber($this->examDate);

            if ($this->prescriptionNumber === null) {
                $this->addError('prescriptionNumber', 'Urutan No. Resep pada tanggal ini sudah mencapai 9999.');
            }
        } catch (QueryException) {
            $this->addError('prescriptionNumber', 'No. Resep sementara tidak dapat diambil dari Khanza.');
        }
    }

    #[Computed]
    public function prescriptionStock(): array
    {
        try {
            return app(CpptCatalog::class)->stock((string) $this->visit->kd_poli);
        } catch (QueryException) {
            return ['depot' => null, 'items' => []];
        }
    }

    #[Computed]
    public function examinations(): Paginator
    {
        $this->visit;

        return DB::connection('khanza')->table('pemeriksaan_ralan as exam')
            ->leftJoin('pegawai as staff', 'staff.nik', '=', 'exam.nip')
            ->where('exam.no_rawat', $this->visitNumber)
            ->orderByDesc('exam.tgl_perawatan')
            ->orderByDesc('exam.jam_rawat')
            ->select('exam.*', 'staff.nama as staff_name')
            ->simplePaginate(10, pageName: 'cpptPage');
    }

    #[Computed]
    public function catalogRecords(): Collection
    {
        $this->visit;

        if ($this->section === 'diagnosa') {
            return $this->outpatientDiagnoses()
                ->get(['diagnosis.prioritas', 'diagnosis.kd_penyakit', 'master.nm_penyakit', 'diagnosis.status_penyakit']);
        }

        abort_unless($this->section === 'resep', 404);

        return $this->outpatientPrescriptionItems()->get([
            'prescription.no_resep', 'prescription.tgl_peresepan', 'prescription.jam_peresepan', 'prescription.kd_dokter',
            'prescription.tgl_perawatan', 'prescription.tgl_penyerahan',
            'item.kode_brng', 'medicine.nama_brng', 'item.jml', 'item.aturan_pakai',
        ]);
    }

    private function outpatientPrescriptionItems(): Builder
    {
        return DB::connection('khanza')->table('resep_obat as prescription')
            ->leftJoin('resep_dokter as item', 'item.no_resep', '=', 'prescription.no_resep')
            ->leftJoin('databarang as medicine', 'medicine.kode_brng', '=', 'item.kode_brng')
            ->where('prescription.no_rawat', $this->visitNumber)
            ->where('prescription.status', 'ralan')
            ->orderByDesc('prescription.tgl_peresepan')
            ->orderByDesc('prescription.jam_peresepan')
            ->orderBy('item.kode_brng');
    }

    private function outpatientDiagnoses(): Builder
    {
        return DB::connection('khanza')->table('diagnosa_pasien as diagnosis')
            ->leftJoin('penyakit as master', 'master.kd_penyakit', '=', 'diagnosis.kd_penyakit')
            ->where('diagnosis.no_rawat', $this->visitNumber)->where('diagnosis.status', 'Ralan')
            ->orderBy('diagnosis.prioritas');
    }

    public function saveCatalog(array $items, WriteCpptCatalog $writer): void
    {
        Gate::authorize('write-khanza-cppt');
        abort_unless($this->canSaveSection && $this->tab === 'input' && in_array($this->section, ['diagnosa', 'resep'], true), 403);
        $this->resetValidation('catalog');
        $prescription = $this->section === 'resep';
        $rules = [
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['array:code,quantity,directions'],
            'items.*.code' => ['required', 'string', 'max:15', 'distinct'],
        ];

        if ($prescription) {
            $rules += [
                'items.*.quantity' => ['required', 'numeric', 'gt:0'],
                'items.*.directions' => ['required', 'string', 'max:150'],
                'date' => ['required', 'date_format:Y-m-d'],
                'time' => ['required', 'regex:/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/'],
            ];

            foreach ($items as &$item) {
                if (is_array($item) && is_string($item['directions'] ?? null)) {
                    $item['directions'] = trim($item['directions']);
                }
            }
            unset($item);
        }

        $validator = validator(['items' => $items, 'date' => $this->examDate, 'time' => $this->examTime], $rules, [
            'items.required' => 'Pilih setidaknya satu item.',
            'items.*.directions.required' => 'Isi Aturan Pakai untuk setiap obat terpilih.',
            'items.*.directions.max' => 'Aturan Pakai maksimal 150 karakter.',
            'items.*.quantity.gt' => 'Qty harus lebih dari nol.',
        ]);

        if ($validator->fails()) {
            $this->addError('catalog', $validator->errors()->first());

            return;
        }

        try {
            if ($prescription) {
                if ($this->prescriptionNumber === null || ! str_starts_with($this->prescriptionNumber, str_replace('-', '', $this->examDate))) {
                    $this->generatePrescriptionNumber(app(CpptCatalog::class));
                }

                if ($this->prescriptionNumber === null) {
                    return;
                }

                $writer->savePrescription($this->scopedVisit(), $this->prescriptionNumber, $this->examDate, $this->examTime, $items, auth()->user()->khanza_staff_code);
                $this->prescriptionNumber = null;
            } else {
                $writer->saveDiagnoses($this->scopedVisit(), $items);
            }
        } catch (UniqueConstraintViolationException) {
            $this->addError('catalog', $prescription ? 'No. Resep sudah dipakai. Generate nomor baru.' : 'Diagnosa sudah tercatat di Khanza.');

            return;
        } catch (QueryException) {
            $this->addError('catalog', 'Data belum dapat disimpan ke Khanza.');

            return;
        }

        unset($this->catalogRecords);
        $this->tab = 'data';
        $this->dispatch('cppt-catalog-saved');
        Flux::toast(heading: $prescription ? 'Resep tersimpan' : 'Diagnosa tersimpan',
            text: 'Data untuk No. Rawat '.$this->visitNumber.' sudah tercatat di Khanza.',
            variant: 'success');
    }

    public function editExamination(string $date, string $time): void
    {
        Gate::authorize('write-khanza-cppt');
        abort_unless($this->section === 'pemeriksaan', 403);
        $this->visit;

        validator(['date' => $date, 'time' => $time], [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i:s'],
        ])->validate();

        $exam = $this->ownedExamination($date, $time)->first();
        abort_if($exam === null, 404);

        $this->resetValidation();
        $this->editingExamination = ['date' => $exam->tgl_perawatan, 'time' => $exam->jam_rawat];
        $this->examDate = $exam->tgl_perawatan;
        $this->examTime = $exam->jam_rawat;
        $this->clockRunning = false;
        $this->notes = array_intersect_key((array) $exam, self::NOTES);
        $this->vitals = array_intersect_key((array) $exam, self::VITALS);
        $this->consciousness = (string) $exam->kesadaran;
        $this->allergy = (string) $exam->alergi;
        $this->dispatch('cppt-examination-picked');
    }

    private function ownedExamination(string $date, string $time): Builder
    {
        return DB::connection('khanza')->table('pemeriksaan_ralan')
            ->where('no_rawat', $this->visitNumber)
            ->where('nip', auth()->user()->khanza_staff_code)
            ->where('tgl_perawatan', $date)
            ->where('jam_rawat', $time);
    }

    public function saveExamination(): void
    {
        abort_if($this->editingExamination !== null, 403);
        $this->persistExamination();
    }

    public function updateExamination(): void
    {
        abort_if($this->editingExamination === null, 403);
        $this->persistExamination();
    }

    private function persistExamination(): void
    {
        abort_unless($this->section === 'pemeriksaan', 403);
        $user = auth()->user();
        $original = $this->editingExamination;
        $adminEntry = $user->khanza_admin && $original === null;
        if (! $adminEntry) {
            Gate::authorize('write-khanza-cppt');
        } elseif ($this->selectedExaminerCode === null) {
            throw ValidationException::withMessages(['examination' => 'Pilih dokter pemeriksa terlebih dahulu.']);
        }

        $this->resetValidation('examination');
        $rules = [
            'examDate' => ['required', 'date_format:Y-m-d'],
            'examTime' => ['required', 'regex:/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/'],
            'notes' => ['array:'.implode(',', array_keys(self::NOTES))],
            'vitals' => ['array:'.implode(',', array_keys(self::VITALS))],
            'consciousness' => ['required', Rule::in(self::CONSCIOUSNESS)],
            'allergy' => ['nullable', 'string', 'max:80'],
        ];
        $attributes = [];

        foreach (self::NOTES as $key => $label) {
            $rules['notes.'.$key] = ['nullable', 'string', 'max:2000'];
            $attributes['notes.'.$key] = $label;
        }

        foreach (self::VITALS as $key => [$label, $limit]) {
            $rules['vitals.'.$key] = ['nullable', 'string', 'max:'.$limit];
            $attributes['vitals.'.$key] = $label;
        }

        $data = $this->validate($rules, attributes: $attributes + [
            'examDate' => 'Tanggal pemeriksaan',
            'examTime' => 'Jam pemeriksaan',
            'consciousness' => 'Kesadaran',
            'allergy' => 'Alergi',
        ]);
        $notes = $data['notes'] ?? [];
        $vitals = $data['vitals'] ?? [];

        if (! collect([...$notes, ...$vitals, $data['allergy']])->contains(fn ($value) => filled($value))) {
            throw ValidationException::withMessages(['examination' => 'Isi setidaknya satu catatan, tanda vital, atau keterangan alergi.']);
        }

        $staffCode = $adminEntry ? $this->selectedExaminerCode : $user->khanza_staff_code;
        $khanza = DB::connection('khanza');

        try {
            $khanza->transaction(function () use ($khanza, $data, $notes, $vitals, $staffCode, $original, $adminEntry): void {
                $visit = $this->scopedVisit()->lockForUpdate()->first(['visits.stts', 'visits.status_bayar']);
                abort_if($visit === null, 404);

                if ($visit->stts === 'Batal' || ! $khanza->table('pegawai')->where('nik', $staffCode)->exists()) {
                    throw ValidationException::withMessages(['examination' => 'Kunjungan dibatalkan atau identitas pemeriksa sudah tidak tersedia di Khanza.']);
                }
                if ($adminEntry && $khanza->table('dokter')->where('kd_dokter', $staffCode)->where('status', '1')->lockForUpdate()->first(['kd_dokter']) === null) {
                    throw ValidationException::withMessages(['examination' => 'Dokter pemeriksa sudah tidak aktif. Pilih dokter lain.']);
                }

                $fields = array_fill_keys([...array_keys(self::NOTES), ...array_keys(self::VITALS)], '');

                $values = array_replace($fields, array_map(
                    fn ($value) => trim((string) $value),
                    $notes + $vitals,
                ), [
                    'no_rawat' => $this->visitNumber,
                    'tgl_perawatan' => $data['examDate'],
                    'jam_rawat' => strlen($data['examTime']) === 5 ? $data['examTime'].':00' : $data['examTime'],
                    'kesadaran' => $data['consciousness'],
                    'alergi' => trim((string) $data['allergy']),
                    'nip' => $staffCode,
                ]);

                if ($original === null) {
                    $khanza->table('pemeriksaan_ralan')->insert($values);

                    return;
                }

                if ($visit->status_bayar !== 'Belum Bayar' || $khanza->table('billing')->where('no_rawat', $this->visitNumber)->lockForUpdate()->first(['no_rawat'])) {
                    throw ValidationException::withMessages(['examination' => 'Kunjungan sudah memiliki pembayaran atau billing.']);
                }

                $exam = $this->ownedExamination($original['date'], $original['time']);
                if ((clone $exam)->lockForUpdate()->first(['nip']) === null) {
                    throw ValidationException::withMessages(['examination' => 'Catatan yang diedit sudah tidak tersedia.']);
                }

                $exam->update($values);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $this->addError('examination', 'Sudah ada pemeriksaan pada tanggal dan jam tersebut. Periksa daftar di bawah atau pilih waktu lain.');

            return;
        } catch (QueryException) {
            $this->addError('examination', 'Pemeriksaan belum dapat disimpan ke Khanza.');

            return;
        }

        if ($adminEntry) {
            Log::notice('Pemeriksaan CPPT dicatat oleh admin.', [
                'admin_id' => $user->id,
                'kd_dokter' => $staffCode,
                'no_rawat' => $this->visitNumber,
                'tgl_perawatan' => $data['examDate'],
                'jam_rawat' => $data['examTime'],
            ]);
        }
        $this->reset(['notes', 'vitals', 'consciousness', 'allergy', 'editingExamination']);
        $this->resetPage('cpptPage');
        unset($this->examinations);
        Flux::toast(
            heading: $original === null ? 'Pemeriksaan tersimpan' : 'Pemeriksaan diperbarui',
            text: 'Catatan CPPT sudah tercatat di Khanza.',
            variant: 'success',
        );
    }
};
