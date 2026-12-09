<?php

namespace App\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

class ReadCpptPatientHistory
{
    public function visits(string $medicalRecord): Builder
    {
        return DB::connection('khanza')->table('reg_periksa')->where('no_rkm_medis', $medicalRecord);
    }

    public function read(string $medicalRecord, string $tab, string $number): Paginator
    {
        $db = DB::connection('khanza');
        $visits = $this->visits($medicalRecord);
        if ($tab === 'kunjungan') {
            return $this->visitSummaries($medicalRecord)->simplePaginate(15, pageName: 'patientHistoryPage');
        }

        $visit = $visits->where('no_rawat', $number)->first(['status_lanjut']);
        abort_if($visit === null, 404);
        $inpatient = $visit->status_lanjut === 'Ranap';
        if ($tab === 'soap') {
            $table = $inpatient ? 'pemeriksaan_ranap' : 'pemeriksaan_ralan';

            return $db->table($table.' as exam')->leftJoin('pegawai as examiner', 'examiner.nik', '=', 'exam.nip')
                ->where('exam.no_rawat', $number)->orderByDesc('exam.tgl_perawatan')->orderByDesc('exam.jam_rawat')
                ->simplePaginate(15, ['exam.*', 'examiner.nama as examiner_name'], 'patientHistoryPage');
        }

        $prefix = $inpatient ? 'rawat_inap_' : 'rawat_jl_';
        $catalog = $inpatient ? 'jns_perawatan_inap' : 'jns_perawatan';
        $treatments = null;
        foreach (['dr' => 'Dokter', 'pr' => 'Paramedis', 'drpr' => 'Dokter dan paramedis'] as $suffix => $provider) {
            $query = $db->table($prefix.$suffix.' as treatment')
                ->leftJoin($catalog.' as catalog', 'catalog.kd_jenis_prw', '=', 'treatment.kd_jenis_prw')
                ->where('treatment.no_rawat', $number)
                ->select('treatment.tgl_perawatan', 'treatment.jam_rawat', 'treatment.kd_jenis_prw', 'catalog.nm_perawatan')
                ->selectRaw('? as provider_type', [$provider]);
            $treatments = $treatments === null ? $query : $treatments->unionAll($query);
        }

        return $db->query()->fromSub($treatments, 'treatments')->orderByDesc('tgl_perawatan')->orderByDesc('jam_rawat')
            ->orderBy('kd_jenis_prw')->orderBy('provider_type')->simplePaginate(15, pageName: 'patientHistoryPage');
    }

    public function visitSummaries(string $medicalRecord): Builder
    {
        return $this->visits($medicalRecord)
            ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'reg_periksa.kd_poli')
            ->select('reg_periksa.no_rawat', 'reg_periksa.tgl_registrasi', 'reg_periksa.status_lanjut', 'reg_periksa.stts', 'clinic.nm_poli')
            ->orderByDesc('reg_periksa.tgl_registrasi')->orderByDesc('reg_periksa.no_rawat');
    }
}
