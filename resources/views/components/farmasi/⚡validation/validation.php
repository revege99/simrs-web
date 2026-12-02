<?php

use App\Actions\CpptCatalog;
use App\Actions\ValidatePharmacyPrescription;
use Flux\Flux;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public array $prescription = [];

    #[Locked]
    public array $medicines = [];

    #[Locked]
    public array $compounds = [];

    #[Locked]
    public array $stock = ['depot' => null, 'items' => []];

    public string $validationDate = '';

    public string $validationTime = '';

    public bool $clockRunning = true;

    public function boot(): void
    {
        Gate::authorize('view-khanza-pharmacy', 'validasi');
    }

    #[Computed]
    public function canPost(): bool
    {
        return $this->prescription['status'] === 'ralan' && $this->compounds === []
            && ! config('simrs.pharmacy.batch_stock') && Gate::allows('view-khanza-pharmacy', 'posting');
    }

    public function saveValidation(array $items, ValidatePharmacyPrescription $action): void
    {
        Gate::authorize('view-khanza-pharmacy', 'posting');
        abort_unless($this->canPost, 403);
        $this->resetValidation('submission');
        $time = $this->clockRunning ? now('Asia/Jakarta')->format('H:i:s') : $this->validationTime;
        if (strlen($time) === 5) {
            $time .= ':00';
        }

        $validator = validator(['date' => $this->validationDate, 'time' => $time, 'items' => $items], [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i:s'],
            'items' => ['required', 'array', 'list', 'max:100'],
            'items.*' => ['array:code,quantity,directions'],
            'items.*.code' => ['required', 'string', 'max:15', 'distinct:ignore_case'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.directions' => ['required', 'string', 'max:150', 'regex:/\S/'],
        ], [
            'items.required' => 'Isi Qty untuk setidaknya satu obat.',
            'items.*.directions.required' => 'Isi Aturan Pakai untuk setiap obat yang diberikan.',
            'items.*.directions.regex' => 'Isi Aturan Pakai untuk setiap obat yang diberikan.',
        ]);
        if ($validator->fails()) {
            $this->addError('submission', $validator->errors()->first());

            return;
        }

        $data = $validator->validated();
        try {
            $action->handle($this->prescription['no_resep'], $data['date'], $data['time'], $data['items'], $this->medicines, auth()->user());
        } catch (QueryException) {
            $this->addError('submission', 'Transaksi Khanza gagal dan dibatalkan. Periksa kembali sebelum mencoba lagi.');

            return;
        }

        Flux::toast(heading: 'Resep tervalidasi', text: 'Obat, stok, dan jurnal telah tercatat di Khanza.', variant: 'success');
        $this->redirectRoute('farmasi.index');
    }

    public function mount(string $recipeNumber, string $careType): void
    {
        abort_unless(in_array($careType, ['ralan', 'ranap'], true), 404);
        $db = DB::connection('khanza');
        $prescription = $db->table('resep_obat as recipe')
            ->join('reg_periksa as visit', 'visit.no_rawat', '=', 'recipe.no_rawat')
            ->leftJoin('pasien as patient', 'patient.no_rkm_medis', '=', 'visit.no_rkm_medis')
            ->leftJoin('dokter as doctor', 'doctor.kd_dokter', '=', 'recipe.kd_dokter')
            ->where('recipe.no_resep', $recipeNumber)
            ->where('recipe.status', $careType)
            ->first(['recipe.no_resep', 'recipe.no_rawat', 'recipe.status', 'recipe.tgl_peresepan', 'recipe.jam_peresepan',
                'recipe.tgl_perawatan', 'recipe.tgl_penyerahan', 'visit.no_rkm_medis', 'visit.kd_poli', 'patient.nm_pasien', 'doctor.nm_dokter']);

        abort_if($prescription === null, 404);
        abort_unless(in_array($prescription->tgl_perawatan, [null, '0000-00-00'], true)
            && in_array($prescription->tgl_penyerahan, [null, '0000-00-00'], true), 409, 'Resep sudah divalidasi atau diserahkan.');

        $this->prescription = (array) $prescription;
        $now = now('Asia/Jakarta');
        $this->validationDate = $now->toDateString();
        $this->validationTime = $now->format('H:i:s');
        $this->stock = $this->readStock($prescription, app(CpptCatalog::class));
        $this->medicines = $db->table('resep_dokter as item')
            ->leftJoin('databarang as medicine', 'medicine.kode_brng', '=', 'item.kode_brng')
            ->where('item.no_resep', $recipeNumber)
            ->orderBy('item.kode_brng')
            ->get(['item.kode_brng as code', 'medicine.nama_brng as name', 'medicine.kode_sat as unit', 'item.jml as quantity', 'item.aturan_pakai as directions'])
            ->map(fn (object $item): array => (array) $item)->all();

        $this->compounds = $db->table('resep_dokter_racikan as compound')
            ->leftJoin('resep_dokter_racikan_detail as ingredient', fn (JoinClause $join) => $join
                ->on('ingredient.no_resep', '=', 'compound.no_resep')->on('ingredient.no_racik', '=', 'compound.no_racik'))
            ->leftJoin('databarang as medicine', 'medicine.kode_brng', '=', 'ingredient.kode_brng')
            ->where('compound.no_resep', $recipeNumber)
            ->orderBy('compound.no_racik')->orderBy('ingredient.kode_brng')
            ->get(['compound.no_racik', 'compound.nama_racik', 'compound.jml_dr', 'compound.aturan_pakai',
                'ingredient.kode_brng', 'ingredient.jml', 'medicine.nama_brng'])
            ->groupBy('no_racik')
            ->map(function ($items): array {
                $compound = $items->first();

                return [
                    'name' => $compound->nama_racik,
                    'quantity' => $compound->jml_dr,
                    'directions' => $compound->aturan_pakai,
                    'ingredients' => $items->whereNotNull('kode_brng')->map(fn (object $item): array => [
                        'name' => $item->nama_brng ?? $item->kode_brng,
                        'quantity' => $item->jml,
                    ])->values()->all(),
                ];
            })->values()->all();
    }

    private function readStock(object $prescription, CpptCatalog $catalog): array
    {
        try {
            if ($prescription->status === 'ralan') {
                return $catalog->stock((string) $prescription->kd_poli);
            }

            $depot = config('simrs.pharmacy.depot') ?: DB::connection('khanza')->table('kamar_inap as stay')
                ->join('kamar as room', 'room.kd_kamar', '=', 'stay.kd_kamar')
                ->leftJoin('set_depo_ranap as depot', 'depot.kd_bangsal', '=', 'room.kd_bangsal')
                ->where('stay.no_rawat', $prescription->no_rawat)
                ->orderByDesc('stay.tgl_masuk')->orderByDesc('stay.jam_masuk')
                ->value('depot.kd_depo');

            return $catalog->stockForDepot($depot);
        } catch (QueryException) {
            return ['depot' => null, 'items' => []];
        }
    }
};
