<?php

namespace App\Actions;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

class WriteCpptCatalog
{
    /** @param list<array{code: string, nonSpesialis?: bool|null}> $items */
    public function saveDiagnoses(Builder $visitScope, array $items): void
    {
        $khanza = $visitScope->getConnection();

        $khanza->transaction(function () use ($khanza, $visitScope, $items): void {
            $visit = $this->lockVisit($visitScope);
            $codes = array_column($items, 'code');
            if ($khanza->table('penyakit')->whereIn('kd_penyakit', $codes)->count() !== count($codes)) {
                throw ValidationException::withMessages(['catalog' => 'Salah satu kode diagnosa belum tersedia di master penyakit Khanza.']);
            }

            $existing = $khanza->table('diagnosa_pasien')->where('no_rawat', $visit->no_rawat)->where('status', 'Ralan');
            $newCodes = array_values(array_diff($codes, (clone $existing)->pluck('kd_penyakit')->all()));
            if ($newCodes === []) {
                throw ValidationException::withMessages(['catalog' => 'Diagnosa yang dipilih sudah tercatat.']);
            }

            $priority = (int) (clone $existing)->max('prioritas');
            if ($priority + count($newCodes) > 127) {
                throw ValidationException::withMessages(['catalog' => 'Jumlah diagnosa melebihi batas urutan di Khanza.']);
            }

            $history = $khanza->table('diagnosa_pasien as diagnosis')
                ->join('reg_periksa as visit', 'visit.no_rawat', '=', 'diagnosis.no_rawat')
                ->where('visit.no_rkm_medis', $visit->no_rkm_medis)
                ->whereIn('diagnosis.kd_penyakit', $newCodes)
                ->pluck('diagnosis.kd_penyakit')->all();

            $rows = [];
            $itemsByCode = array_column($items, null, 'code');
            foreach ($newCodes as $code) {
                $item = $itemsByCode[$code];
                $nonSpecialist = array_key_exists('nonSpesialis', $item) ? $item['nonSpesialis'] : true;
                $rows[] = [
                    'no_rawat' => $visit->no_rawat,
                    'kd_penyakit' => $code,
                    'status' => 'Ralan',
                    'prioritas' => ++$priority,
                    'status_penyakit' => in_array($code, $history, true) ? 'Lama' : 'Baru',
                    'nonSpesialis' => match ($nonSpecialist) {
                        true => 'true',
                        false => 'false',
                        null => null,
                    },
                ];
            }
            $khanza->table('diagnosa_pasien')->insert($rows);
        }, attempts: 3);
    }

    /** @param list<array{code: string, quantity: int|float|numeric-string, directions: string}> $items */
    public function savePrescription(Builder $visitScope, string $number, string $date, string $time, array $items, string $staffCode): void
    {
        $khanza = $visitScope->getConnection();

        $khanza->transaction(function () use ($khanza, $visitScope, $number, $date, $time, $items, $staffCode): void {
            $visit = $this->lockVisit($visitScope);
            $codes = array_column($items, 'code');
            $medicineNames = $khanza->table('databarang')->where('status', '1')->whereIn('kode_brng', $codes)->pluck('nama_brng', 'kode_brng');
            if ($medicineNames->count() !== count($codes)) {
                throw ValidationException::withMessages(['catalog' => 'Salah satu obat sudah tidak aktif di Khanza.']);
            }

            $this->insertPrescriptionHeader($khanza, [
                'no_resep' => $number,
                'no_rawat' => $visit->no_rawat,
                'kd_dokter' => $visit->kd_dokter,
                'tgl_perawatan' => '0000-00-00',
                'jam' => '00:00:00',
                'tgl_peresepan' => $date,
                'jam_peresepan' => strlen($time) === 5 ? $time.':00' : $time,
                'status' => 'ralan',
                'tgl_penyerahan' => '0000-00-00',
                'jam_penyerahan' => '00:00:00',
            ]);

            $khanza->table('resep_dokter')->insert(array_map(fn (array $item): array => [
                'no_resep' => $number,
                'kode_brng' => $item['code'],
                'jml' => $item['quantity'],
                'aturan_pakai' => $item['directions'],
            ], $items));

            $examinations = $khanza->table('pemeriksaan_ralan')
                ->where('no_rawat', $visit->no_rawat)
                ->where('nip', $staffCode);
            $exam = (clone $examinations)->orderByDesc('tgl_perawatan')->orderByDesc('jam_rawat')
                ->lockForUpdate()->first(['tgl_perawatan', 'jam_rawat', 'rtl']);

            if ($exam === null) {
                return;
            }

            $lines = array_map(fn (array $item): string => sprintf('%s Jumlah %s Aturan Pakai %s',
                $medicineNames[$item['code']],
                (string) (0 + $item['quantity']),
                $item['directions'],
            ), $items);
            $summary = "- Resep :\n".implode("\n", $lines);
            $previousPlan = rtrim((string) $exam->rtl);

            $examinations->where('tgl_perawatan', $exam->tgl_perawatan)->where('jam_rawat', $exam->jam_rawat)
                ->update(['rtl' => $previousPlan === '' ? $summary : $previousPlan."\n\n".$summary]);
        }, attempts: 3);
    }

    private function lockVisit(Builder $visitScope): object
    {
        $visit = (clone $visitScope)->lockForUpdate()->first(['visits.no_rawat', 'visits.no_rkm_medis', 'visits.kd_dokter', 'visits.stts']);
        abort_if($visit === null, 404);

        if ($visit->stts === 'Batal') {
            throw ValidationException::withMessages(['catalog' => 'Kunjungan ini sudah dibatalkan.']);
        }

        return $visit;
    }

    /** @param array<string, string> $header */
    private function insertPrescriptionHeader(Connection $khanza, array $header): void
    {
        if (! in_array($khanza->getDriverName(), ['mysql', 'mariadb'], true)) {
            $khanza->table('resep_obat')->insert($header);

            return;
        }

        // Khanza uses zero dates to mark prescriptions waiting for pharmacy processing.
        $mode = (string) $khanza->selectOne('SELECT @@SESSION.sql_mode AS mode')->mode;
        $prescriptionMode = implode(',', array_diff(explode(',', $mode), ['NO_ZERO_DATE', 'NO_ZERO_IN_DATE']));

        if ($prescriptionMode !== $mode) {
            $khanza->statement('SET SESSION sql_mode = ?', [$prescriptionMode]);
        }

        try {
            $khanza->table('resep_obat')->insert($header);
        } finally {
            if ($prescriptionMode !== $mode) {
                $khanza->statement('SET SESSION sql_mode = ?', [$mode]);
            }
        }
    }
}
