<?php

namespace App\Concerns;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

trait FiltersKhanzaVisits
{
    public string $filterSearch = '';

    public string $filterStartDate = '';

    public string $filterEndDate = '';

    public string $filterDoctorCode = '';

    public string $filterClinicCode = '';

    #[Locked]
    public array $appliedVisitFilters = [];

    protected function initializeVisitFilters(string $date): void
    {
        $stored = session()->get($this->visitFilterSessionKey(), []);
        $applied = $stored['applied'] ?? [];
        $this->filterStartDate = $applied['filterStartDate'] ?? $date;
        $this->filterEndDate = $applied['filterEndDate'] ?? $date;
        $this->filterDoctorCode = $applied['filterDoctorCode'] ?? '';
        $this->filterClinicCode = $applied['filterClinicCode'] ?? '';
        $this->filterSearch = $stored['search'] ?? '';
        $this->applyVisitFilters();
    }

    public function updatedFilterSearch(): void
    {
        session()->put($this->visitFilterSessionKey().'.search', mb_substr($this->filterSearch, 0, 75));
    }

    private function visitFilterSessionKey(): string
    {
        return 'visit_filters.'.auth()->id().'.'.$this->getName();
    }

    protected function filteredVisitQuery(): Builder
    {
        $filters = $this->appliedVisitFilters;
        $doctorCode = $this->signedInDoctorCode() ?? $filters['filterDoctorCode'];
        $search = mb_substr(trim($this->filterSearch), 0, 75);
        $pattern = '%'.$this->escapeLikePattern($search).'%';

        return DB::connection('khanza')->table('reg_periksa as visits')
            ->leftJoin('pasien as patients', 'patients.no_rkm_medis', '=', 'visits.no_rkm_medis')
            ->leftJoin('dokter as doctors', 'doctors.kd_dokter', '=', 'visits.kd_dokter')
            ->leftJoin('poliklinik as clinics', 'clinics.kd_poli', '=', 'visits.kd_poli')
            ->leftJoin('penjab as payers', 'payers.kd_pj', '=', 'visits.kd_pj')
            ->whereBetween('visits.tgl_registrasi', [$filters['filterStartDate'], $filters['filterEndDate']])
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("patients.nm_pasien LIKE ? ESCAPE '='", [$pattern])
                ->orWhereRaw("visits.no_rkm_medis LIKE ? ESCAPE '='", [$pattern])
                ->orWhereRaw("visits.no_rawat LIKE ? ESCAPE '='", [$pattern])
                ->orWhereRaw("visits.no_reg LIKE ? ESCAPE '='", [$pattern])))
            ->when($doctorCode !== '', fn ($query) => $query->where('visits.kd_dokter', $doctorCode))
            ->when($filters['filterClinicCode'] !== '', fn ($query) => $query->where('visits.kd_poli', $filters['filterClinicCode']))
            ->orderByDesc('visits.tgl_registrasi')
            ->orderByDesc('visits.jam_reg')
            ->orderByDesc('visits.no_rawat');
    }

    public function applyVisitFilters(): void
    {
        $this->filterDoctorCode = $this->signedInDoctorCode() ?? $this->filterDoctorCode;

        $this->appliedVisitFilters = $this->validate([
            'filterStartDate' => ['required', 'date_format:Y-m-d'],
            'filterEndDate' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:filterStartDate'],
            'filterDoctorCode' => ['string', 'max:20'],
            'filterClinicCode' => ['string', 'max:5'],
        ], [
            'filterStartDate.required' => 'Isi tanggal awal.',
            'filterStartDate.date_format' => 'Tanggal awal tidak valid.',
            'filterEndDate.required' => 'Isi tanggal akhir.',
            'filterEndDate.date_format' => 'Tanggal akhir tidak valid.',
            'filterEndDate.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
        ]);

        session()->put($this->visitFilterSessionKey().'.applied', $this->appliedVisitFilters);
        unset($this->visits);
    }

    private function signedInDoctorCode(): ?string
    {
        return config('simrs.khanza_auth.enabled') ? auth()->user()?->khanza_doctor_code : null;
    }

    private function escapeLikePattern(string $search): string
    {
        return strtr($search, ['=' => '==', '%' => '=%', '_' => '=_']);
    }

    #[Computed]
    public function visitFilterOptions(): array
    {
        try {
            $khanza = DB::connection('khanza');

            return [
                'doctors' => $khanza->table('dokter')->where('status', '1')->orderBy('nm_dokter')->pluck('nm_dokter', 'kd_dokter'),
                'clinics' => $khanza->table('poliklinik')->where('status', '1')->orderBy('nm_poli')->pluck('nm_poli', 'kd_poli'),
            ];
        } catch (QueryException) {
            return [];
        }
    }
}
