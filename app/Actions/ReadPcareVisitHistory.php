<?php

namespace App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

class ReadPcareVisitHistory
{
    public const TYPES = [
        'kunjungan' => ['pcare_kunjungan_umum', 'Kunjungan'],
        'subspesialis' => ['pcare_rujuk_subspesialis', 'Rujukan Subspesialis'],
        'khusus' => ['pcare_rujuk_khusus', 'Rujukan Khusus'],
    ];

    public function forPatient(string $rm, ?string $start = null, ?string $end = null, string $pageName = 'bridgingPage'): ?Paginator
    {
        $db = DB::connection('khanza');
        $history = null;
        $details = [
            'doctor' => ['nmDokter'], 'complaint' => ['keluhan'], 'sent_status' => ['status'],
            'facility' => ['nmPPK', 'NmPPKRujukanKhusus', 'kdPPK'], 'referral_date' => ['tglEstRujuk'],
            'specialty' => ['nmSubSpesialis', 'nmKhusus'], 'tacc' => ['nmTACC'],
            'tacc_reason' => ['alasanTACC'], 'referral_note' => ['catatan'],
        ];

        try {
            $schema = $db->getSchemaBuilder();
            $grammar = $db->getQueryGrammar();
            foreach (self::TYPES as $type => [$table, $label]) {
                $columns = $schema->getColumnListing($table);
                if ($columns === []) {
                    continue;
                }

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

            if ($history === null) {
                return null;
            }

            $today = CarbonImmutable::today('Asia/Jakarta');

            $query = $db->query()->fromSub($history, 'pcare_history')->select('pcare_history.*');

            return $this->selectBridgingCareType($query, 'pcare_history.no_rawat')
                ->orderByDesc('tglDaftar')->orderByDesc('no_rawat')->orderBy('record_type')
                ->simplePaginate(20, ['*'], $pageName)
                ->through(function (object $record) use ($today): object {
                    if ($record->record_type === 'subspesialis'
                        && validator(['date' => $record->tglDaftar], ['date' => 'required|date_format:Y-m-d'])->passes()) {
                        $issued = CarbonImmutable::parse($record->tglDaftar, 'Asia/Jakarta')->startOfDay();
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

    public function selectBridgingCareType(Builder $query, string $visitColumn): Builder
    {
        $db = $query->getConnection();
        if (! $db->getSchemaBuilder()->hasColumn('pcare_pendaftaran', 'kdTkp')) {
            return $query->selectRaw('NULL as care_type');
        }

        return $query->addSelect(['care_type' => $db->table('pcare_pendaftaran')
            ->select('kdTkp')->whereColumn('no_rawat', $visitColumn)->limit(1)]);
    }
}
