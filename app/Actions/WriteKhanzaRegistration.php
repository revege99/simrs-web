<?php

namespace App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WriteKhanzaRegistration
{
    /**
     * @param array{
     *     visitNumber: string, registrationNumber: string, registrationDate: string, registrationTime: string,
     *     medicalRecordNumber: string, doctorCode: string, clinicCode: string, guarantor: string, payerCode: string
     * } $data
     */
    public function handle(array $data, ?string $originalVisitNumber = null, ?string $version = null): void
    {
        $khanza = DB::connection('khanza');

        $khanza->transaction(function () use ($khanza, $data, $originalVisitNumber, $version): void {
            // Serialize web registrations for the same doctor before checking No. Registrasi.
            $doctor = $khanza->table('dokter')
                ->where('kd_dokter', $data['doctorCode'])->where('status', '1')->lockForUpdate()->first(['kd_dokter']);

            $original = $originalVisitNumber === null ? null : $this->lockMutableVisit(
                $khanza,
                $originalVisitNumber,
                requireUnlinked: $data['visitNumber'] !== $originalVisitNumber,
            );

            if ($original !== null && $this->version($original) !== $version) {
                throw ValidationException::withMessages(['visitAction' => 'Registrasi sudah berubah di Khanza. Buka ulang form edit.']);
            }

            $patient = $khanza->table('pasien')->where('no_rkm_medis', $data['medicalRecordNumber'])
                ->lockForUpdate()->first(['nm_pasien', 'alamat', 'kd_kel', 'kd_kec', 'kd_kab', 'keluarga', 'tgl_daftar', 'tgl_lahir']);
            $clinic = $khanza->table('poliklinik')->where('kd_poli', $data['clinicCode'])
                ->where('status', '1')->first(['registrasi', 'registrasilama']);
            $payerExists = $khanza->table('penjab')->where('kd_pj', $data['payerCode'])->exists();

            $errors = [];
            if ($doctor === null) {
                $errors['doctorCode'] = 'Pilih dokter yang masih aktif.';
            }
            if ($patient === null || trim((string) $patient->nm_pasien) === '') {
                $errors['medicalRecordNumber'] = 'Pilih pasien dengan nama yang tercatat di Khanza.';
            }
            if ($clinic === null) {
                $errors['clinicCode'] = 'Pilih unit atau poli yang masih aktif.';
            }
            if (! $payerExists) {
                $errors['payerCode'] = 'Pilih jenis bayar yang tercatat di Khanza.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $visits = $khanza->table('reg_periksa')
                ->when($originalVisitNumber !== null, fn ($query) => $query->where('no_rawat', '<>', $originalVisitNumber));
            if ((clone $visits)->where('no_rawat', $data['visitNumber'])->exists()) {
                throw ValidationException::withMessages(['visitNumber' => 'No. Rawat sudah dipakai. Masukkan nomor lain.']);
            }
            if ((clone $visits)->where('tgl_registrasi', $data['registrationDate'])
                ->where('kd_dokter', $data['doctorCode'])->where('no_reg', $data['registrationNumber'])->exists()) {
                throw ValidationException::withMessages(['registrationNumber' => 'No. Registrasi sudah dipakai dokter ini pada tanggal tersebut.']);
            }
            if ($khanza->table('kamar_inap as stays')->join('reg_periksa as visits', 'visits.no_rawat', '=', 'stays.no_rawat')
                ->where('visits.no_rkm_medis', $data['medicalRecordNumber'])->where('stays.stts_pulang', '-')->exists()) {
                throw ValidationException::withMessages(['medicalRecordNumber' => 'Pasien masih dalam perawatan di kamar inap.']);
            }

            $newPatient = $patient->tgl_daftar === $data['registrationDate'];
            $returningToClinic = (clone $visits)->where('no_rkm_medis', $data['medicalRecordNumber'])
                ->where('kd_poli', $data['clinicCode'])->exists();

            $address = implode(', ', array_filter([
                trim((string) $patient->alamat),
                $khanza->table('kelurahan')->where('kd_kel', $patient->kd_kel)->value('nm_kel'),
                $khanza->table('kecamatan')->where('kd_kec', $patient->kd_kec)->value('nm_kec'),
                $khanza->table('kabupaten')->where('kd_kab', $patient->kd_kab)->value('nm_kab'),
            ]));

            [$age, $ageUnit] = $this->ageAtRegistration($patient->tgl_lahir, $data['registrationDate']);

            $existingPatient = $original !== null && $original->no_rkm_medis === $data['medicalRecordNumber'];
            $sameClinic = $original !== null && $original->kd_poli === $data['clinicCode'];
            $sameDate = $original !== null && $original->tgl_registrasi === $data['registrationDate'];
            $samePatientAndDate = $existingPatient && $sameDate;
            $existingTariff = $samePatientAndDate && $sameClinic;

            $values = [
                'no_rawat' => $data['visitNumber'],
                'no_reg' => $data['registrationNumber'],
                'tgl_registrasi' => $data['registrationDate'],
                'jam_reg' => strlen($data['registrationTime']) === 5 ? $data['registrationTime'].':00' : $data['registrationTime'],
                'kd_dokter' => $data['doctorCode'],
                'no_rkm_medis' => $data['medicalRecordNumber'],
                'kd_poli' => $data['clinicCode'],
                'p_jawab' => $data['guarantor'],
                'almt_pj' => $existingPatient ? $original->almt_pj : mb_substr($address, 0, 200),
                'hubunganpj' => $existingPatient ? $original->hubunganpj : $patient->keluarga,
                'biaya_reg' => $existingTariff ? $original->biaya_reg : ($newPatient ? $clinic->registrasi : $clinic->registrasilama),
                'stts_daftar' => $samePatientAndDate ? $original->stts_daftar : ($newPatient ? 'Baru' : 'Lama'),
                'kd_pj' => $data['payerCode'],
                'umurdaftar' => $samePatientAndDate ? $original->umurdaftar : $age,
                'sttsumur' => $samePatientAndDate ? $original->sttsumur : $ageUnit,
                'status_poli' => $existingPatient && $sameClinic ? $original->status_poli : ($returningToClinic ? 'Lama' : 'Baru'),
            ];

            if ($original !== null) {
                $changes = array_diff_assoc($values, (array) $original);
                if ($changes !== []) {
                    $khanza->table('reg_periksa')->where('no_rawat', $originalVisitNumber)->update($changes);
                }
            } else {
                $visits->insert($values + [
                    'stts' => 'Belum',
                    'status_lanjut' => 'Ralan',
                    'status_bayar' => 'Belum Bayar',
                ]);
            }
        }, attempts: 3);
    }

    public function version(object $visit): string
    {
        return hash('sha256', serialize([
            $visit->no_rawat, $visit->no_reg, $visit->tgl_registrasi, $visit->jam_reg,
            $visit->kd_dokter, $visit->no_rkm_medis, $visit->kd_poli, $visit->p_jawab, $visit->kd_pj,
        ]));
    }

    public function delete(string $visitNumber): void
    {
        $this->deleteMany([$visitNumber]);
    }

    /** @param list<string> $visitNumbers */
    public function deleteMany(array $visitNumbers): void
    {
        $khanza = DB::connection('khanza');
        sort($visitNumbers, SORT_STRING);

        $khanza->transaction(function () use ($khanza, $visitNumbers): void {
            foreach ($visitNumbers as $visitNumber) {
                $this->lockMutableVisit($khanza, $visitNumber);
            }
            $khanza->table('reg_periksa')->whereIn('no_rawat', $visitNumbers)->delete();
        }, attempts: 3);
    }

    private function lockMutableVisit(Connection $khanza, string $visitNumber, bool $requireUnlinked = true): object
    {
        $visit = $khanza->table('reg_periksa')->where('no_rawat', $visitNumber)->lockForUpdate()->first();

        if ($visit === null) {
            throw ValidationException::withMessages(['visitAction' => 'Kunjungan sudah tidak ditemukan di Khanza.']);
        }

        if ($visit->stts !== 'Belum' || $visit->status_lanjut !== 'Ralan' || $visit->status_bayar !== 'Belum Bayar') {
            throw ValidationException::withMessages(['visitAction' => 'Hanya registrasi rawat jalan yang belum diproses dan belum dibayar yang dapat diubah atau dihapus.']);
        }

        if ($khanza->table('billing')->where('no_rawat', $visitNumber)->lockForUpdate()->first(['no_rawat']) !== null
            || ($requireUnlinked && $this->hasRelatedRecords($khanza, $visitNumber))) {
            throw ValidationException::withMessages(['visitAction' => 'Kunjungan sudah memiliki billing atau data terkait di Khanza.']);
        }

        return $visit;
    }

    private function hasRelatedRecords(Connection $khanza, string $visitNumber): bool
    {
        $references = match ($khanza->getDriverName()) {
            'mariadb', 'mysql' => $khanza->table('information_schema.KEY_COLUMN_USAGE')
                ->where('REFERENCED_TABLE_SCHEMA', $khanza->getDatabaseName())
                ->where('REFERENCED_TABLE_NAME', 'reg_periksa')
                ->where('REFERENCED_COLUMN_NAME', 'no_rawat')
                ->selectRaw('TABLE_SCHEMA as related_schema, TABLE_NAME as related_table, COLUMN_NAME as related_column')
                ->distinct()
                ->get()
                ->map(fn (object $reference) => [$reference->related_schema.'.'.$reference->related_table, $reference->related_column]),
            'sqlite' => collect($khanza->getSchemaBuilder()->getTables())->flatMap(
                fn (array $table) => collect($khanza->getSchemaBuilder()->getForeignKeys($table['name']))
                    ->filter(fn (array $key) => $key['foreign_table'] === 'reg_periksa'
                        && in_array('no_rawat', $key['foreign_columns'], true))
                    ->map(fn (array $key) => [$table['name'], $key['columns'][array_search('no_rawat', $key['foreign_columns'], true)]]),
            ),
        };

        if ($khanza->getDriverName() === 'sqlite') {
            return $references->contains(fn (array $reference) => $khanza->table($reference[0])
                ->where($reference[1], $visitNumber)->exists());
        }

        foreach ($references->chunk(30) as $group) {
            $queries = $group->map(fn (array $reference) => $khanza->table($reference[0])
                ->selectRaw('1')->where($reference[1], $visitNumber)->limit(1));
            $combined = $queries->shift();

            foreach ($queries as $query) {
                $combined->unionAll($query);
            }

            if ($khanza->query()->fromSub($combined, 'related_registrations')->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @return array{int|null, string|null} */
    private function ageAtRegistration(?string $birthDate, string $registrationDate): array
    {
        if ($birthDate === null || $birthDate === '0000-00-00' || $birthDate > $registrationDate) {
            return [null, null];
        }

        $age = CarbonImmutable::parse($birthDate, 'Asia/Jakarta')
            ->diff(CarbonImmutable::parse($registrationDate, 'Asia/Jakarta'));

        return match (true) {
            $age->y > 0 => [$age->y, 'Th'],
            $age->m > 0 => [$age->m, 'Bl'],
            default => [$age->d, 'Hr'],
        };
    }
}
