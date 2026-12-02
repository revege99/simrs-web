<?php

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

    #[Locked]
    public string $section;

    #[Locked]
    public string $careType = 'ralan';

    #[Locked]
    public string $tab = 'resep';

    public string $date = '';

    public string $endDate = '';

    public string $serviceStatus = 'pending';

    public string $search = '';

    public array $selectedRecipes = [];

    public function mount(string $section, string $careType = 'ralan'): void
    {
        abort_unless(in_array($section, ['daftar', 'nomor'], true), 404);
        abort_unless(in_array($careType, ['ralan', 'ranap'], true), 404);
        $this->section = $section;
        $this->careType = $careType;
        $this->date = $this->endDate = now('Asia/Jakarta')->toDateString();
    }

    #[Computed]
    public function canViewPrescriptions(): bool
    {
        return Gate::allows('view-khanza-pharmacy', $this->section);
    }

    #[Computed]
    public function canOpenValidation(): bool
    {
        return $this->section === 'daftar' && $this->tab === 'resep' && $this->serviceStatus === 'pending'
            && Gate::allows('view-khanza-pharmacy', 'validasi');
    }

    public function openValidation(): void
    {
        abort_unless($this->canOpenValidation, 403);
        $number = count($this->selectedRecipes) === 1 ? reset($this->selectedRecipes) : null;

        if (! is_string($number) || ! $this->prescriptions?->contains(fn ($recipe) => $recipe->no_resep === $number
            && in_array($recipe->tgl_penyerahan, [null, '0000-00-00'], true))) {
            $this->addError('selectedRecipes', 'Pilih satu resep yang belum diserahkan dan masih tampil di halaman ini.');

            return;
        }

        $this->redirectRoute('farmasi.validasi', ['careType' => $this->careType, 'recipe' => $number]);
    }

    public function showTab(string $tab): void
    {
        Gate::authorize('view-khanza-pharmacy', $this->section);
        abort_unless($this->section === 'daftar' && in_array($tab, ['resep', 'detail'], true), 404);
        $this->tab = $tab;
        $this->reset('selectedRecipes');
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'date', 'endDate', 'serviceStatus'], true)) {
            $this->reset('selectedRecipes');
            $this->resetValidation('selectedRecipes');
            $this->resetPage();
        }
    }

    #[Computed]
    public function prescriptions(): ?Paginator
    {
        if (! $this->canViewPrescriptions) {
            return null;
        }

        $search = trim($this->search);

        if ($this->section === 'nomor' && ($search === '' || mb_strlen($search) > 14)) {
            return new Paginator([], 25);
        }

        if ($this->section === 'daftar' && validator([
            'date' => $this->date, 'endDate' => $this->endDate, 'status' => $this->serviceStatus, 'search' => $search,
        ], [
            'date' => ['required', 'date_format:Y-m-d'],
            'endDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:date'],
            'status' => ['in:pending,served'],
            'search' => ['max:100'],
        ])->fails()) {
            return new Paginator([], 25);
        }

        try {
            $query = DB::connection('khanza')->table('resep_obat as recipe')
                ->join('reg_periksa as visit', 'visit.no_rawat', '=', 'recipe.no_rawat')
                ->leftJoin('pasien as patient', 'patient.no_rkm_medis', '=', 'visit.no_rkm_medis')
                ->leftJoin('dokter as doctor', 'doctor.kd_dokter', '=', 'recipe.kd_dokter')
                ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'visit.kd_poli')
                ->leftJoin('penjab as payer', 'payer.kd_pj', '=', 'visit.kd_pj');

            if ($this->section === 'nomor') {
                $query->where('recipe.no_resep', $search);
            } else {
                $query->where('recipe.status', $this->careType)->whereBetween('recipe.tgl_peresepan', [$this->date, $this->endDate]);

                if ($this->serviceStatus === 'pending') {
                    $query->where(fn (Builder $status) => $status->whereNull('recipe.tgl_perawatan')->orWhere('recipe.tgl_perawatan', '0000-00-00'));
                } else {
                    $query->where('recipe.tgl_perawatan', '<>', '0000-00-00');
                }

                if ($search !== '') {
                    $query->where(fn (Builder $matches) => $matches
                        ->whereLike('recipe.no_resep', '%'.$search.'%')
                        ->orWhereLike('recipe.no_rawat', '%'.$search.'%')
                        ->orWhereLike('visit.no_rkm_medis', '%'.$search.'%')
                        ->orWhereLike('patient.nm_pasien', '%'.$search.'%')
                        ->orWhereLike('doctor.nm_dokter', '%'.$search.'%')
                        ->orWhereLike('clinic.nm_poli', '%'.$search.'%')
                        ->orWhereLike('payer.png_jawab', '%'.$search.'%'));
                }
            }

            $query->select([
                'recipe.no_resep', 'recipe.tgl_peresepan', 'recipe.jam_peresepan', 'recipe.no_rawat',
                'visit.no_rkm_medis', 'patient.nm_pasien', 'doctor.nm_dokter', 'clinic.nm_poli', 'payer.png_jawab',
                'recipe.tgl_perawatan', 'recipe.jam', 'recipe.tgl_penyerahan', 'recipe.jam_penyerahan',
            ]);

            if ($this->tab === 'detail') {
                return $this->withMedicineDetails($query)->simplePaginate(25);
            }

            return $query->orderByDesc('recipe.tgl_peresepan')->orderByDesc('recipe.jam_peresepan')->orderByDesc('recipe.no_resep')
                ->simplePaginate(25);
        } catch (QueryException) {
            return null;
        }
    }

    private function withMedicineDetails(Builder $recipes): Builder
    {
        $standard = (clone $recipes)
            ->join('resep_dokter as item', 'item.no_resep', '=', 'recipe.no_resep')
            ->leftJoin('databarang as medicine', 'medicine.kode_brng', '=', 'item.kode_brng')
            ->selectRaw("'obat' as item_type, '' as group_code, item.kode_brng as item_code, COALESCE(medicine.nama_brng, item.kode_brng) as item_name, item.aturan_pakai, NULL as compound_name");

        $compounded = (clone $recipes)
            ->join('resep_dokter_racikan as compound', 'compound.no_resep', '=', 'recipe.no_resep')
            ->leftJoin('resep_dokter_racikan_detail as ingredient', fn ($join) => $join
                ->on('ingredient.no_resep', '=', 'compound.no_resep')->on('ingredient.no_racik', '=', 'compound.no_racik'))
            ->leftJoin('databarang as medicine', 'medicine.kode_brng', '=', 'ingredient.kode_brng')
            ->selectRaw("'racikan' as item_type, compound.no_racik as group_code, ingredient.kode_brng as item_code, COALESCE(medicine.nama_brng, ingredient.kode_brng, compound.nama_racik) as item_name, compound.aturan_pakai, compound.nama_racik as compound_name");

        return $recipes->getConnection()->query()
            ->fromSub($standard->unionAll($compounded), 'details')
            ->selectRaw('details.*, DENSE_RANK() OVER (ORDER BY no_rawat DESC) AS visit_group')
            ->orderByDesc('no_rawat')->orderByDesc('tgl_peresepan')->orderByDesc('jam_peresepan')
            ->orderByDesc('no_resep')->orderBy('item_type')->orderBy('group_code')->orderBy('item_code');
    }
};
