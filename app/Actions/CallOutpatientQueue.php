<?php

namespace App\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class CallOutpatientQueue
{
    public function __construct(private AntrolClient $antrol) {}

    public function candidate(string $mode, string $doctor, string $clinic, ?string $selected): ?object
    {
        $db = DB::connection('khanza');
        $today = now('Asia/Jakarta')->toDateString();
        $scope = ['kd_dokter' => $doctor, 'kd_poli' => $clinic];
        $query = $db->table('reg_periksa as visit')
            ->join('pasien as patient', 'patient.no_rkm_medis', '=', 'visit.no_rkm_medis')
            ->leftJoin('maping_poliklinik_pcare as mapping', 'mapping.kd_poli_rs', '=', 'visit.kd_poli')
            ->where('visit.kd_dokter', $doctor)->where('visit.kd_poli', $clinic)
            ->where('visit.tgl_registrasi', $today)->where('visit.status_lanjut', 'Ralan')->where('visit.stts', '<>', 'Batal')
            ->select('visit.no_rawat', 'visit.no_reg', 'patient.nm_pasien', 'patient.no_peserta', 'mapping.kd_poli_pcare');

        if ($mode === 'direct') {
            return $query->where('visit.no_rawat', $selected)->first();
        }

        $skipped = $db->table('antrian_skip')->where('kd_dokter', $doctor)
            ->where('tanggal', '>=', $today.' 00:00:00')->whereNotNull('no_rawat')->pluck('no_rawat');
        if ($mode === 'skipped') {
            return $query->whereIn('visit.no_rawat', $skipped)->orderBy('visit.no_rawat')->first();
        }
        $current = $db->table('antripoli')->where($scope + ['tanggal' => $today])
            ->orderByDesc('no_rawat')->value('no_rawat');
        $resolved = $db->table('outpatient_queue_calls')->where($scope + ['queue_date' => $today])
            ->whereIn('status', ['hadir', 'tidak_hadir'])->pluck('no_rawat');

        return $query->whereIn('visit.stts', ['Belum', 'Berkas Diterima'])
            ->when($current, fn (Builder $query) => $query->where('visit.no_rawat', '>', $current))
            ->whereNotIn('visit.no_rawat', $skipped->merge($resolved)->all())
            ->orderBy('visit.no_rawat')->first();
    }

    public function handle(string $mode, string $doctor, string $clinic, string $number, string $status, int $userId, ?string $ip): string
    {
        $db = DB::connection('khanza');
        $now = now('Asia/Jakarta');
        $date = $now->toDateString();
        $scope = ['kd_dokter' => $doctor, 'kd_poli' => $clinic];
        $key = ['no_rawat' => $number];

        $result = $db->transaction(function () use ($db, $mode, $doctor, $clinic, $number, $status, $now, $date, $scope, $key): array {
            $db->table('dokter')->where('kd_dokter', $doctor)->lockForUpdate()->first();
            $visit = $this->candidate($mode, $doctor, $clinic, $number);
            if ($visit?->no_rawat !== $number) {
                throw ValidationException::withMessages(['queueCall' => 'Antrean sudah berubah. Buka pilihan panggilan kembali.']);
            }
            $ledger = $db->table('outpatient_queue_calls')->where($key)->first();
            $updates = $scope + ['queue_date' => $date, 'status' => $status, 'called_at' => $now->format('Y-m-d H:i:s.u')];

            if ($status === 'skip') {
                $db->table('antrian_skip')->updateOrInsert($key, [
                    'kd_dokter' => $doctor, 'no_reg' => $visit->no_reg, 'tanggal' => $now->toDateTimeString(),
                ]);
                $db->table('outpatient_queue_calls')->updateOrInsert($key, $updates);

                return ['message' => 'Pasien masuk antrean skip.'];
            }

            $card = trim((string) $visit->no_peserta);
            $mappedClinic = trim((string) $visit->kd_poli_pcare);
            $send = ! in_array($ledger?->bpjs_outcome, ['success', 'pending', 'uncertain'], true)
                && preg_match('/^[0-9]{13}$/D', $card) && $mappedClinic !== '';
            $bpjsStatus = $status === 'hadir' ? 1 : 2;
            if ($send) {
                $updates += ['bpjs_status' => $bpjsStatus, 'bpjs_outcome' => 'pending',
                    'bpjs_called_at' => $now->toDateTimeString()];
            }

            $db->table('outpatient_queue_calls')->updateOrInsert($key, $updates);
            $active = $scope + ['tanggal' => $date];
            $db->table('antripoli')->updateOrInsert($active + $key, ['noReg' => $visit->no_reg, 'status' => '0']);
            $db->table('antripoli')->where($active)->where('no_rawat', '<>', $number)->delete();
            $db->table('antrian_skip')->where($key)->delete();

            return [
                'payload' => $send ? ['tanggalperiksa' => $date, 'kodepoli' => $mappedClinic,
                    'nomorkartu' => $card, 'status' => $bpjsStatus, 'waktu' => $now->getTimestampMs()] : null,
                'message' => match ($ledger?->bpjs_outcome) {
                    'success' => 'Display diperbarui. Antrol sudah pernah menerima status pasien ini.',
                    'pending', 'uncertain' => 'Display diperbarui. Hasil pengiriman Antrol sebelumnya perlu diperiksa.',
                    default => 'Display diperbarui. Pastikan kartu BPJS dan mapping poli tersedia.',
                },
            ];
        });

        if (empty($result['payload'])) {
            return $result['message'];
        }

        try {
            $reply = $this->antrol->callQueue($result['payload'], $userId, $ip);
        } catch (Throwable) {
            $db->table('outpatient_queue_calls')->where($key)->update([
                'bpjs_outcome' => 'uncertain', 'bpjs_message' => 'Hasil pengiriman belum pasti.',
            ]);

            return 'Display diperbarui. Hasil pengiriman Antrol belum pasti.';
        }
        $db->table('outpatient_queue_calls')->where($key)->update([
            'bpjs_outcome' => $reply['outcome'], 'bpjs_code' => $reply['code'],
            'bpjs_message' => $reply['message'], 'bpjs_reference' => $reply['reference'],
        ]);

        return 'Display diperbarui. Antrol: '.$reply['message'];
    }

    public function display(): array
    {
        $db = DB::connection('khanza');
        $today = now('Asia/Jakarta')->toDateString();
        $calls = $db->table('outpatient_queue_calls')->where('queue_date', $today)->where('status', '<>', 'skip')
            ->orderByDesc('called_at')->orderByDesc('no_rawat')->limit(8)->pluck('called_at', 'no_rawat');
        $details = $db->table('reg_periksa as visit')
            ->join('pasien as patient', 'patient.no_rkm_medis', '=', 'visit.no_rkm_medis')
            ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'visit.kd_poli')
            ->whereIn('visit.no_rawat', $calls->keys())
            ->get(['visit.no_rawat', 'visit.no_reg as number', 'patient.nm_pasien as patient', 'clinic.nm_poli as clinic'])
            ->keyBy('no_rawat');
        $recent = $calls->filter(fn (string $time, string $visit): bool => $details->has($visit))
            ->map(fn (string $time, string $visit): array => [
                'number' => $details[$visit]->number, 'patient' => $details[$visit]->patient,
                'clinic' => $details[$visit]->clinic, 'called_at' => $time,
            ])->values();
        $clinics = $db->table('antripoli as queue')
            ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'queue.kd_poli')
            ->where('queue.tanggal', $today)->orderBy('clinic.nm_poli')
            ->distinct()->get(['queue.noReg as number', 'clinic.nm_poli as clinic']);

        return ['latest' => $recent->first(), 'recent' => $recent->skip(1)->values()->all(), 'clinics' => $clinics->all()];
    }
}
