<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class CallOutpatientQueue
{
    public function __construct(private AntrolClient $antrol) {}

    public function candidate(string $mode, string $doctor, ?string $clinic, ?string $selected): ?object
    {
        $db = DB::connection('khanza');
        $today = now('Asia/Jakarta')->toDateString();
        $query = $db->table('reg_periksa as visit')
            ->join('pasien as patient', 'patient.no_rkm_medis', '=', 'visit.no_rkm_medis')
            ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'visit.kd_poli')
            ->join('maping_poliklinik_pcare as mapping', 'mapping.kd_poli_rs', '=', 'visit.kd_poli')
            ->where('mapping.panggil_poli', 1)
            ->where('mapping.polisakit', 'true')
            ->where('visit.kd_dokter', $doctor)->when($clinic !== null, fn ($query) => $query->where('visit.kd_poli', $clinic))
            ->where('visit.tgl_registrasi', $today)->where('visit.status_lanjut', 'Ralan')->where('visit.stts', '<>', 'Batal')
            ->select('visit.no_rawat', 'visit.no_reg', 'visit.kd_poli', 'clinic.nm_poli', 'patient.nm_pasien', 'patient.no_peserta', 'mapping.kd_poli_pcare');

        if ($mode === 'direct') {
            return $query->where('visit.no_rawat', $selected)->first();
        }

        $skipped = $db->table('antrian_skip')->where('kd_dokter', $doctor)
            ->where('tanggal', '>=', $today.' 00:00:00')->whereNotNull('no_rawat')->pluck('no_rawat');
        if ($mode === 'skipped') {
            return $query->whereIn('visit.no_rawat', $skipped)->get()
                ->sortBy($this->queueOrder(...))->first();
        }
        $current = $db->table('antripoli')
            ->where('kd_dokter', $doctor)->when($clinic !== null, fn ($query) => $query->where('kd_poli', $clinic))
            ->where('tanggal', $today)->orderByDesc('no_rawat')->first(['no_rawat', 'noReg as no_reg']);
        $currentOrder = $current === null ? null : $this->queueOrder($current);

        return $query->whereNotIn('visit.no_rawat', $skipped->all())
            ->when($current !== null, fn ($query) => $query->where('visit.no_rawat', '<>', $current->no_rawat))
            ->get()->sortBy($this->queueOrder(...))
            ->first(fn (object $visit): bool => $currentOrder === null || $this->queueOrder($visit) > $currentOrder);
    }

    /** @return array{int, string} */
    private function queueOrder(object $visit): array
    {
        $hasNumber = preg_match('/([0-9]+)$/D', trim((string) $visit->no_reg), $parts) === 1;

        return [$hasNumber ? (int) $parts[1] : PHP_INT_MAX, (string) $visit->no_rawat];
    }

    public function handle(string $mode, string $doctor, string $clinic, string $number, string $status, int $userId, ?string $ip, bool $doctorWide = false): string
    {
        $db = DB::connection('khanza');
        $now = now('Asia/Jakarta');
        $date = $now->toDateString();
        $scope = ['kd_dokter' => $doctor, 'kd_poli' => $clinic];
        $key = ['no_rawat' => $number];

        $queueScope = $doctorWide ? ['kd_dokter' => $doctor] : $scope;
        $result = $db->transaction(function () use ($db, $mode, $doctor, $clinic, $number, $status, $now, $date, $scope, $queueScope, $key, $doctorWide): array {
            $db->table('dokter')->where('kd_dokter', $doctor)->lockForUpdate()->first();
            $visit = $this->candidate($mode, $doctor, $doctorWide ? null : $clinic, $number);
            if ($visit?->no_rawat !== $number || $visit->kd_poli !== $clinic) {
                throw ValidationException::withMessages(['queueCall' => 'Antrean sudah berubah. Buka pilihan panggilan kembali.']);
            }
            $ledger = $db->table('outpatient_queue_calls')->where($key)->lockForUpdate()->first();
            $updates = $scope + ['queue_date' => $date, 'status' => $status, 'called_at' => $ledger?->called_at ?? $now->format('Y-m-d H:i:s.u')];

            if ($status === 'skip') {
                $db->table('antrian_skip')->updateOrInsert($key, [
                    'kd_dokter' => $doctor, 'no_reg' => $visit->no_reg, 'tanggal' => $now->toDateTimeString(),
                ]);
                $db->table('outpatient_queue_calls')->updateOrInsert($key, $updates);

                return ['message' => 'Pasien masuk antrean skip.'];
            }

            $card = trim((string) $visit->no_peserta);
            $mappedClinic = trim((string) $visit->kd_poli_pcare);
            $alreadyRecorded = $db->table('antrean_fktp_attendances')->where($key)->exists();
            $bpjsStatus = $status === 'hadir' ? 1 : 2;
            $validMapping = preg_match('/^[0-9]{13}$/D', $card) && $mappedClinic !== '';
            $send = $validMapping && ! $alreadyRecorded;
            if ($send) {
                $updates += ['bpjs_status' => $bpjsStatus, 'bpjs_outcome' => 'pending',
                    'bpjs_called_at' => $now->toDateTimeString(), 'bpjs_code' => null, 'bpjs_message' => null, 'bpjs_reference' => null];
            }

            $db->table('outpatient_queue_calls')->updateOrInsert($key, $updates);
            $active = $scope + ['tanggal' => $date];
            $db->table('antripoli')->updateOrInsert($active + $key, ['noReg' => $visit->no_reg, 'status' => '0']);
            $db->table('antripoli')->where($queueScope)->where('tanggal', '<', $date)->delete();
            $db->table('antripoli')->where($queueScope + ['tanggal' => $date])->where('no_rawat', '<>', $number)->delete();
            $db->table('antrian_skip')->where($key)->delete();

            return [
                'payload' => $send ? ['tanggalperiksa' => $date, 'kodepoli' => $mappedClinic,
                    'nomorkartu' => $card, 'status' => $bpjsStatus, 'waktu' => $now->getTimestampMs()] : null,
                'message' => $alreadyRecorded
                    ? 'Display diperbarui. Antrol sudah pernah menerima status pasien ini.'
                    : 'Display diperbarui. Pastikan kartu BPJS dan mapping poli tersedia.',
            ];
        });

        if (empty($result['payload'])) {
            return $result['message'];
        }

        try {
            $reply = $this->antrol->callQueue($result['payload'], $userId, $ip);
        } catch (Throwable) {
            $reply = ['outcome' => 'uncertain', 'code' => null, 'message' => 'Hasil pengiriman belum pasti.', 'reference' => null];
        }
        $recorded = $db->transaction(function () use ($db, $key, $reply, $result, $now): bool {
            $db->table('outpatient_queue_calls')->where($key)->lockForUpdate()->first();
            if ($db->table('antrean_fktp_attendances')->where($key)->exists()) {
                return true;
            }

            $db->table('outpatient_queue_calls')->where($key)->update([
                'bpjs_status' => $result['payload']['status'], 'bpjs_called_at' => $now->toDateTimeString(),
                'bpjs_outcome' => $reply['outcome'], 'bpjs_code' => $reply['code'],
                'bpjs_message' => $reply['message'], 'bpjs_reference' => $reply['reference'],
            ]);

            if ($reply['outcome'] === 'success' && $reply['code'] === 200) {
                $payload = $result['payload'];
                $db->table('antrean_fktp_attendances')->insertOrIgnore($key + [
                    'waktu_hadir' => $payload['status'] === 1 ? $now->toDateTimeString() : null,
                    'waktu_tidak_hadir' => $payload['status'] === 2 ? $now->toDateTimeString() : null,
                    'waktu_payload' => $payload['waktu'],
                ]);
            }

            return false;
        }, attempts: 3);

        return $recorded
            ? 'Display diperbarui. Antrol sudah pernah menerima status pasien ini.'
            : 'Display diperbarui. Antrol: '.$reply['message'];
    }

    public function announce(string $mode, string $doctor, ?string $clinic, ?string $selected): ?object
    {
        $db = DB::connection('khanza');

        return $db->transaction(function () use ($db, $mode, $doctor, $clinic, $selected): ?object {
            $db->table('dokter')->where('kd_dokter', $doctor)->lockForUpdate()->first();
            $visit = $this->candidate($mode, $doctor, $clinic, $selected);
            if ($visit === null) {
                return null;
            }

            $now = now('Asia/Jakarta');
            $db->table('outpatient_queue_calls')->updateOrInsert(
                ['no_rawat' => $visit->no_rawat],
                fn (bool $exists): array => [
                    'called_at' => $now->format('Y-m-d H:i:s.u'),
                ] + ($exists ? [] : [
                    'queue_date' => $now->toDateString(), 'kd_dokter' => $doctor, 'kd_poli' => $visit->kd_poli, 'status' => 'dipanggil',
                ]),
            );

            return $visit;
        }, attempts: 3);
    }

    public function display(): array
    {
        $db = DB::connection('khanza');
        $today = now('Asia/Jakarta')->toDateString();
        $calls = $db->table('outpatient_queue_calls')->where('queue_date', $today)
            ->orderByDesc('called_at')->orderByDesc('no_rawat')->limit(8)->pluck('called_at', 'no_rawat');
        $details = $db->table('reg_periksa as visit')
            ->join('pasien as patient', 'patient.no_rkm_medis', '=', 'visit.no_rkm_medis')
            ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'visit.kd_poli')
            ->leftJoin('dokter as doctor', 'doctor.kd_dokter', '=', 'visit.kd_dokter')
            ->whereIn('visit.no_rawat', $calls->keys())
            ->get(['visit.no_rawat', 'visit.no_reg as number', 'patient.nm_pasien as patient', 'clinic.nm_poli as clinic', 'doctor.nm_dokter as doctor'])
            ->keyBy('no_rawat');
        $recent = $calls->filter(fn (string $time, string $visit): bool => $details->has($visit))
            ->map(fn (string $time, string $visit): array => [
                'number' => $details[$visit]->number, 'patient' => $details[$visit]->patient,
                'clinic' => $details[$visit]->clinic, 'doctor' => $details[$visit]->doctor, 'called_at' => $time,
            ])->values();
        $clinics = $db->table('antripoli as queue')
            ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'queue.kd_poli')
            ->where('queue.tanggal', $today)->orderBy('clinic.nm_poli')
            ->distinct()->get(['queue.noReg as number', 'clinic.nm_poli as clinic']);

        return ['latest' => $recent->first(), 'recent' => $recent->skip(1)->values()->all(), 'clinics' => $clinics->all()];
    }
}
