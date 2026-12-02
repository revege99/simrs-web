<?php

namespace App\Actions;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

class DeleteCpptRecords
{
    public function handle(Builder $visitQuery, string $section, string $staffCode, array $keys): void
    {
        $db = $visitQuery->getConnection();

        $db->transaction(function () use ($db, $visitQuery, $section, $staffCode, $keys): void {
            $visit = $visitQuery->lockForUpdate()->first(['visits.no_rawat', 'visits.kd_dokter', 'visits.status_bayar']);
            abort_if($visit === null, 404);

            if ($visit->status_bayar !== 'Belum Bayar' || $db->table('billing')->where('no_rawat', $visit->no_rawat)->lockForUpdate()->first(['no_rawat'])) {
                $this->reject('Kunjungan sudah memiliki pembayaran atau billing.');
            }

            match ($section) {
                'pemeriksaan' => $this->deleteExaminations($db, $visit->no_rawat, $staffCode, $keys),
                'diagnosa' => $this->deleteDiagnoses($db, $visit->no_rawat, $keys),
                'resep' => $this->deletePrescriptions($db, $visit->no_rawat, $visit->kd_dokter, $keys),
                default => abort(403),
            };
        }, attempts: 3);
    }

    private function deleteExaminations(Connection $db, string $visit, string $staffCode, array $keys): void
    {
        foreach ($keys as $key) {
            if (! preg_match('/\A\d{4}-\d{2}-\d{2}\|\d{2}:\d{2}:\d{2}\z/', $key)) {
                $this->reject('Identitas pemeriksaan tidak valid.');
            }

            [$date, $time] = explode('|', $key);
            $deleted = $db->table('pemeriksaan_ralan')->where('no_rawat', $visit)
                ->where('nip', $staffCode)->where('tgl_perawatan', $date)->where('jam_rawat', $time)->delete();

            if ($deleted !== 1) {
                $this->reject('Pemeriksaan sudah tidak tersedia atau dicatat oleh petugas lain.');
            }
        }
    }

    private function deleteDiagnoses(Connection $db, string $visit, array $keys): void
    {
        $diagnoses = $db->table('diagnosa_pasien')->where('no_rawat', $visit)->where('status', 'Ralan');
        if ((clone $diagnoses)->whereIn('kd_penyakit', $keys)->delete() !== count($keys)) {
            $this->reject('Salah satu diagnosa sudah tidak tersedia.');
        }

        $remaining = (clone $diagnoses)->orderBy('prioritas')->orderBy('kd_penyakit')->lockForUpdate()->pluck('kd_penyakit');
        foreach ($remaining as $index => $code) {
            (clone $diagnoses)->where('kd_penyakit', $code)->update(['prioritas' => $index + 1]);
        }
    }

    private function deletePrescriptions(Connection $db, string $visit, string $doctorCode, array $keys): void
    {
        $itemsByPrescription = [];
        foreach ($keys as $key) {
            [$number, $medicine] = array_pad(explode('|', $key, 2), 2, '');
            if ($number === '' || $medicine === '') {
                $this->reject('Identitas obat dalam resep tidak valid.');
            }
            $itemsByPrescription[$number][] = $medicine;
        }

        $numbers = array_map(strval(...), array_keys($itemsByPrescription));
        $prescriptions = $db->table('resep_obat')->where('no_rawat', $visit)->where('status', 'ralan')
            ->where('kd_dokter', $doctorCode)->whereIn('no_resep', $numbers);
        $rows = (clone $prescriptions)->lockForUpdate()->get(['tgl_perawatan', 'tgl_penyerahan']);

        if ($rows->count() !== count($numbers)) {
            $this->reject('Salah satu resep sudah tidak tersedia atau dibuat oleh dokter lain.');
        }

        foreach ($rows as $row) {
            if (! in_array($row->tgl_perawatan, [null, '0000-00-00'], true)) {
                $this->reject('Resep sudah divalidasi Farmasi dan tidak dapat dihapus.');
            }
            if (! in_array($row->tgl_penyerahan, [null, '0000-00-00'], true)) {
                $this->reject('Resep sudah diserahkan dan tidak dapat dihapus.');
            }
        }

        $schema = $db->getSchemaBuilder();
        foreach ([
            'bukti_penyerahan_resep_obat', 'resep_dokter_racikan', 'resep_dokter_racikan_detail',
            'satu_sehat_medicationrequest', 'satu_sehat_medicationrequest_racikan',
            'satu_sehat_medicationstatement', 'satu_sehat_medicationstatement_racikan', 'telaah_farmasi',
        ] as $table) {
            if ($schema->hasTable($table) && $db->table($table)->whereIn('no_resep', $numbers)->lockForUpdate()->first(['no_resep'])) {
                $this->reject('Salah satu resep sudah memiliki data terkait di Khanza.');
            }
        }

        foreach ($itemsByPrescription as $number => $medicineCodes) {
            $items = $db->table('resep_dokter')->where('no_resep', (string) $number);

            if ((clone $items)->whereIn('kode_brng', $medicineCodes)->delete() !== count($medicineCodes)) {
                $this->reject('Salah satu obat sudah tidak tersedia dalam resep.');
            }

            if ($items->lockForUpdate()->first(['kode_brng']) === null) {
                (clone $prescriptions)->where('no_resep', (string) $number)->delete();
            }
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['deletion' => $message]);
    }
}
