<?php

use App\Concerns\FiltersKhanzaVisits;
use Flux\Flux;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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

    public string $filterPayerCode = '';

    #[Locked]
    public bool $monitoring = false;

    #[Locked]
    public bool $serviceTime = false;

    private const BRIDGING_STAGES = [
        'queue_taken' => ['antrean_terkirim_bpjs'],
        'queue_called' => ['antrean_fktp_attendances'],
        'pcare_registered' => ['pcare_pendaftaran'],
        'pcare_served' => ['pcare_kunjungan_umum', 'pcare_rujuk_subspesialis', 'pcare_rujuk_khusus'],
    ];

    public function boot(): void
    {
        Gate::authorize('view-khanza-cppt');
    }

    public function mount(bool $monitoring = false, bool $serviceTime = false): void
    {
        $this->monitoring = $monitoring;
        $this->serviceTime = $serviceTime;
        $this->authorizeMonitoring();
        $this->filterPayerCode = session()->get($this->visitFilterSessionKey().'.applied.filterPayerCode', '');
        $this->initializeVisitFilters(now('Asia/Jakarta')->toDateString());
    }

    public function hydrate(): void
    {
        $this->authorizeMonitoring();
    }

    private function authorizeMonitoring(): void
    {
        abort_if($this->monitoring && ! auth()->user()->khanza_admin, 403);
    }

    public function applyVisitFilters(): void
    {
        try {
            $payer = $this->validate(['filterPayerCode' => ['string', 'max:3']], attributes: ['filterPayerCode' => 'penjab']);
            $this->applyVisitDateRange();
            $this->appliedVisitFilters += $payer;
            session()->put($this->visitFilterSessionKey().'.applied', $this->appliedVisitFilters);
        } catch (ValidationException $exception) {
            Flux::toast(heading: 'Periksa filter', text: $exception->validator->errors()->first(), variant: 'danger');
        }
    }

    #[Computed]
    public function payerOptions(): Collection
    {
        try {
            return DB::connection('khanza')->table('penjab')->orderBy('png_jawab')->pluck('png_jawab', 'kd_pj');
        } catch (QueryException) {
            return collect();
        }
    }

    #[Computed]
    public function visits(): ?Collection
    {
        try {
            $query = $this->filteredVisitQuery()
                ->when(filled($this->appliedVisitFilters['filterPayerCode'] ?? null),
                    fn ($query) => $query->where('visits.kd_pj', $this->appliedVisitFilters['filterPayerCode']));

            if ($this->monitoring) {
                return $this->selectBridgingStages($query)->get();
            }

            $query->leftJoin('antrean_fktp_attendances as attendance', 'attendance.no_rawat', '=', 'visits.no_rawat');
            $columns = [
                'visits.no_reg', 'visits.no_rkm_medis', 'patients.nm_pasien', 'visits.no_rawat', 'visits.tgl_registrasi',
                'attendance.waktu_hadir', 'attendance.waktu_tidak_hadir',
            ];
            if ($this->serviceTime) {
                $query->select($columns)->leftJoin('pcare_kunjungan_umum as general', 'general.no_rawat', '=', 'visits.no_rawat');
                $timestamps = ['CASE WHEN general.status = ? THEN general.created_at END'];
                $schema = $query->getConnection()->getSchemaBuilder();
                foreach (['subspecialty' => 'pcare_rujuk_subspesialis', 'special' => 'pcare_rujuk_khusus'] as $alias => $table) {
                    if ($schema->hasColumn($table, 'created_at')) {
                        $query->leftJoin($table.' as '.$alias, $alias.'.no_rawat', '=', 'visits.no_rawat');
                        $timestamps[] = $alias.'.created_at';
                    }
                }

                return $query->selectRaw('COALESCE('.implode(', ', $timestamps).', NULL) as served_at', ['Terkirim'])->get();
            }

            $sentQueue = DB::connection('khanza')->table('antrean_terkirim_bpjs')
                ->whereIn('status_code', [200, 201])
                ->groupBy('no_rawat')
                ->selectRaw('no_rawat, MIN(tgl_kirim) as taken_at');

            return $query
                ->leftJoinSub($sentQueue, 'sent', 'sent.no_rawat', '=', 'visits.no_rawat')
                ->get([...$columns, 'sent.taken_at', 'attendance.waktu_payload']);
        } catch (QueryException) {
            return null;
        }
    }

    private function selectBridgingStages(Builder $query): Builder
    {
        $db = $query->getConnection();
        $schema = $db->getSchemaBuilder();
        $query->select('visits.no_reg', 'visits.no_rkm_medis', 'patients.nm_pasien', 'visits.no_rawat', 'visits.tgl_registrasi');

        foreach (self::BRIDGING_STAGES as $alias => $tables) {
            $checks = [];
            foreach ($tables as $table) {
                if ($schema->hasTable($table)) {
                    $source = $db->table($table)->selectRaw('1')->whereColumn('no_rawat', 'visits.no_rawat');
                    $checks[] = 'exists ('.$source->toSql().')';
                }
            }

            if ($checks === []) {
                $query->selectRaw('null as '.$alias);

                continue;
            }

            $otherwise = count($checks) === count($tables) ? '0' : 'null';
            $query->selectRaw('case when '.implode(' or ', $checks).' then 1 else '.$otherwise.' end as '.$alias);
        }

        return $query;
    }
};
