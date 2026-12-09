<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class CpptReferralController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(string $visit): Response
    {
        $db = DB::connection('khanza');
        $doctor = auth()->user()->khanza_doctor_code;
        $referral = $db->table('pcare_rujuk_subspesialis as referral')
            ->join('reg_periksa as visit', 'visit.no_rawat', '=', 'referral.no_rawat')
            ->join('pasien as patient', 'patient.no_rkm_medis', '=', 'visit.no_rkm_medis')
            ->leftJoin('dokter as doctor', 'doctor.kd_dokter', '=', 'visit.kd_dokter')
            ->where('visit.no_rawat', $visit)
            ->where('visit.status_lanjut', 'Ralan')
            ->whereColumn('referral.no_rkm_medis', 'visit.no_rkm_medis')
            ->when($doctor !== null, fn ($query) => $query->where('visit.kd_dokter', $doctor))
            ->first(['referral.*', 'patient.nm_pasien as patient_name', 'patient.tgl_lahir as birth_date',
                'patient.jk as sex', 'visit.umurdaftar', 'visit.sttsumur', 'doctor.nm_dokter as doctor_name']);
        abort_if($referral === null || blank($referral->noKunjungan), 404, 'Surat rujukan subspesialis belum tersedia untuk kunjungan ini.');

        $facility = $db->table('setting')->orderByRaw("CASE WHEN aktifkan = 'Yes' THEN 0 ELSE 1 END")
            ->orderBy('nama_instansi')->first(['nama_instansi', 'kode_ppk', 'kabupaten']);
        abort_if(blank($facility?->nama_instansi), 503, 'Identitas FKTP belum tersedia di pengaturan Khanza.');

        $date = $referral->tglDaftar;
        $validUntil = validator(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->passes()
            ? CarbonImmutable::parse($date, 'Asia/Jakarta')->addDays(89)->format('d/m/Y')
            : null;

        return response()->view('cppt-referral-print', compact('referral', 'facility', 'validUntil'))
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
