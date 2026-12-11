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

    public string $filterCareType = '';

    #[Locked]
    public bool $monitoring = false;

    #[Locked]
    public bool $serviceTime = false;

    #[Locked]
    public bool $visitReport = false;

    private const VISIT_TYPES = [
        'pcare_kunjungan_umum' => 'Kunjungan Umum',
        'pcare_rujuk_subspesialis' => 'Rujukan Subspesialis',
        'pcare_rujuk_khusus' => 'Rujukan Khusus',
    ];

    public array $selectedVisitTypes = [];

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

    public function mount(bool $monitoring = false, bool $serviceTime = false, bool $visitReport = false): void
    {
        $this->monitoring = $monitoring;
        $this->serviceTime = $serviceTime;
        $this->visitReport = $visitReport;
        $this->selectedVisitTypes = $visitReport ? array_keys(self::VISIT_TYPES) : [];
        $this->filterPayerCode = session()->get($this->visitFilterSessionKey().'.applied.filterPayerCode', '');
        $this->initializeVisitFilters(now('Asia/Jakarta')->toDateString());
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
    public function visitTypes(): array
    {
        return self::VISIT_TYPES;
    }

    #[Computed]
    public function careTypeOptions(): Collection
    {
        try {
            return DB::connection('khanza')->table('pcare_pendaftaran')
                ->whereNotNull('kdTkp')->where('kdTkp', '<>', '')
                ->distinct()->orderBy('kdTkp')->pluck('kdTkp');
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
                $query->select('visits.no_reg', 'visits.no_rkm_medis', 'patients.nm_pasien', 'visits.no_rawat', 'visits.tgl_registrasi');

                return $this->visitReport ? $this->filterByVisitType($query) : $this->selectBridgingStages($query)->get();
            }

            $query->where(fn (Builder $visits) => $visits->where('visits.stts', '!=', 'Batal')->orWhereNull('visits.stts'))
                ->leftJoin('antrean_fktp_attendances as attendance', 'attendance.no_rawat', '=', 'visits.no_rawat');
            $columns = [
                'visits.no_reg', 'visits.no_rkm_medis', 'patients.nm_pasien', 'visits.no_rawat', 'visits.tgl_registrasi',
                'attendance.waktu_hadir', 'attendance.waktu_tidak_hadir',
            ];
            if ($this->serviceTime) {
                return $this->selectServiceTime($query->select($columns))->get();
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

    private function selectServiceTime(Builder $query): Builder
    {
        $schema = $query->getConnection()->getSchemaBuilder();
        $timestamps = [];
        $bindings = [];
        foreach (array_keys(self::VISIT_TYPES) as $table) {
            if (! $schema->hasColumn($table, 'created_at')) {
                continue;
            }

            $query->leftJoin($table, $table.'.no_rawat', '=', 'visits.no_rawat');
            if ($table === 'pcare_kunjungan_umum') {
                $timestamps[] = 'CASE WHEN pcare_kunjungan_umum.status = ? THEN pcare_kunjungan_umum.created_at END';
                $bindings[] = 'Terkirim';
            } else {
                $timestamps[] = $table.'.created_at';
            }
        }

        return $query->selectRaw(
            $timestamps === [] ? 'NULL as served_at' : 'COALESCE('.implode(', ', $timestamps).', NULL) as served_at',
            $bindings,
        );
    }

    private function filterByVisitType(Builder $query): Collection
    {
        $db = $query->getConnection();
        $schema = $db->getSchemaBuilder();
        $checks = [];
        foreach (self::VISIT_TYPES as $table => $label) {
            if (in_array($table, $this->selectedVisitTypes, true) && $schema->hasTable($table)) {
                $checks[$label] = $db->table($table)->selectRaw('1')->whereColumn('no_rawat', 'visits.no_rawat');
            }
        }

        if ($checks === []) {
            return collect();
        }

        if ($schema->hasTable('pcare_pendaftaran')) {
            $query->leftJoin('pcare_pendaftaran as registration', 'registration.no_rawat', '=', 'visits.no_rawat')
                ->addSelect('registration.noKartu as participant_number', 'registration.kdTkp as care_type')
                ->when($this->filterCareType !== '',
                    fn (Builder $visits) => $visits->where('registration.kdTkp', $this->filterCareType));
        } elseif ($this->filterCareType !== '') {
            return collect();
        }

        $query->where(function (Builder $types) use ($checks): void {
            foreach ($checks as $check) {
                $types->orWhereExists($check);
            }
        });

        $cases = array_map(fn (Builder $check): string => 'when exists ('.$check->toSql().') then ?', $checks);
        $numbers = array_map(static function (Builder $check): string {
            $number = (clone $check)->select('noKunjungan')->orderBy('noKunjungan')->limit(1);

            return 'when exists ('.$check->toSql().') then ('.$number->toSql().')';
        }, $checks);

        return $query->selectRaw('case '.implode(' ', $cases).' end as visit_type', array_keys($checks))
            ->selectRaw('case '.implode(' ', $numbers).' end as pcare_visit_number')
            ->get();
    }

    private function selectBridgingStages(Builder $query): Builder
    {
        $db = $query->getConnection();
        $schema = $db->getSchemaBuilder();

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
