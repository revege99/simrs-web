<?php

namespace App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KioskPatients
{
    private const RM_WITHOUT_CASCADE = [
        'diagnosa_corona', 'pcare_kunjungan_umum', 'pcare_pendaftaran', 'pcare_rujuk_internal',
        'pcare_rujuk_khusus', 'pcare_rujuk_subspesialis', 'sisrute_rujukan_keluar', 'tagihan_sadewa', 'temppanggilrm',
    ];

    public function __construct(private KioskNumberFormat $format) {}

    public function suggestedNumber(): string
    {
        $db = DB::connection('khanza');

        return $this->nextNumber($db, $this->counter($db), $this->format->settings());
    }

    public function find(array $participant, bool $lock = false): ?object
    {
        $query = DB::connection('khanza')->table('pasien')->where(function ($query) use ($participant): void {
            $query->where('no_peserta', $participant['noka']);
            if (preg_match('/^\d{16}$/D', $participant['nik'])) {
                $query->orWhere('no_ktp', $participant['nik']);
            }
        });
        if ($lock) {
            $query->lockForUpdate();
        }
        $patients = $query->limit(2)->get(['no_rkm_medis', 'no_ktp', 'no_peserta']);
        if ($patients->count() > 1) {
            $this->fail('Data pasien perlu disesuaikan oleh petugas.');
        }

        return $patients->first();
    }

    public function findAndSyncIdentity(array $participant): ?object
    {
        $db = DB::connection('khanza');

        return $db->transaction(function () use ($db, $participant): ?object {
            $patient = $this->find($participant, lock: true);
            if ($patient === null) {
                return null;
            }

            $changes = [];
            if (preg_match('/^\d{16}$/D', $participant['nik']) && (string) $patient->no_ktp !== $participant['nik']) {
                $changes['no_ktp'] = $participant['nik'];
            }
            if ((string) $patient->no_peserta !== $participant['noka']) {
                $changes['no_peserta'] = $participant['noka'];
            }
            if ($changes !== []) {
                $db->table('pasien')->where('no_rkm_medis', $patient->no_rkm_medis)->update($changes);
            }

            return $patient;
        }, attempts: 3);
    }

    public function create(array $participant, array $address, string $rm): string
    {
        if (! preg_match('/^\d{16}$/D', $participant['nik']) || blank($participant['tanggal_lahir'])
            || ! in_array($participant['jenis_kelamin'], ['L', 'P'], true)) {
            $this->fail('Data BPJS belum lengkap. Silakan hubungi petugas.');
        }

        $db = DB::connection('khanza');

        return $db->transaction(function () use ($db, $participant, $address, $rm): string {
            $counter = $this->counter($db, lock: true);
            $existing = $this->find($participant, lock: true);
            if ($existing !== null) {
                return $existing->no_rkm_medis;
            }

            [$number, $settings] = $this->availableNumber($db, $rm);
            $today = now('Asia/Jakarta');
            $birth = CarbonImmutable::parse($participant['tanggal_lahir'], 'Asia/Jakarta');
            $age = $birth->diff($today);
            $name = mb_substr(mb_strtoupper($participant['nama']), 0, 40);
            $db->table('pasien')->insert([
                'no_rkm_medis' => $rm, 'nm_pasien' => $name, 'no_ktp' => $participant['nik'], 'jk' => $participant['jenis_kelamin'],
                'tmp_lahir' => '-', 'tgl_lahir' => $birth->toDateString(), 'nm_ibu' => '-', 'alamat' => $address['alamat_detail'],
                'gol_darah' => '-', 'pekerjaan' => '-', 'stts_nikah' => 'BELUM MENIKAH', 'agama' => '-',
                'tgl_daftar' => $today->toDateString(), 'no_tlp' => mb_substr($participant['no_hp'] ?: '-', 0, 40),
                'umur' => "{$age->y} Th {$age->m} Bl {$age->d} Hr", 'pnd' => '-', 'keluarga' => 'DIRI SENDIRI',
                'namakeluarga' => $name, 'kd_pj' => 'BPJ', 'no_peserta' => $participant['noka'],
                'kd_prop' => $this->region($db, 'propinsi', 'kd_prop', 'nm_prop', $address['province_name']),
                'kd_kab' => $this->region($db, 'kabupaten', 'kd_kab', 'nm_kab', $address['regency_name']),
                'kd_kec' => $this->region($db, 'kecamatan', 'kd_kec', 'nm_kec', $address['district_name']),
                'kd_kel' => $this->region($db, 'kelurahan', 'kd_kel', 'nm_kel', $address['village_name']),
                'pekerjaanpj' => '-', 'alamatpj' => mb_substr($address['alamat_detail'], 0, 100),
                'kelurahanpj' => $address['village_name'], 'kecamatanpj' => $address['district_name'],
                'kabupatenpj' => $address['regency_name'], 'propinsipj' => $address['province_name'],
                'perusahaan_pasien' => '-', 'suku_bangsa' => 1, 'bahasa_pasien' => 1, 'cacat_fisik' => 1, 'email' => '-', 'nip' => '-',
            ]);
            $this->advanceCounter($db, $counter, $number, $settings);

            return $rm;
        }, attempts: 3);
    }

    public function writeManual(string $rm, ?string $editing, array $values, array $regions): string
    {
        $db = DB::connection('khanza');

        return $db->transaction(function () use ($db, $rm, $editing, $values, $regions): string {
            $counter = $this->counter($db, lock: true);
            $patients = $db->table('pasien');
            if ($editing !== null && (clone $patients)->where('no_rkm_medis', $editing)->lockForUpdate()->first() === null) {
                $this->fail('Pasien tidak ditemukan.');
            }
            foreach (['no_ktp' => 'NIK', 'no_peserta' => 'Nomor kartu'] as $field => $label) {
                if (! in_array($values[$field], [null, '', '-', '0'], true) && (clone $patients)->where($field, $values[$field])
                    ->when($editing !== null, fn ($query) => $query->where('no_rkm_medis', '<>', $editing))->exists()) {
                    $this->fail($label.' sudah dipakai pasien lain.');
                }
            }
            $values += [
                'kd_prop' => $this->region($db, 'propinsi', 'kd_prop', 'nm_prop', $regions['province']),
                'kd_kab' => $this->region($db, 'kabupaten', 'kd_kab', 'nm_kab', $regions['regency']),
                'kd_kec' => $this->region($db, 'kecamatan', 'kd_kec', 'nm_kec', $regions['district']),
                'kd_kel' => $this->region($db, 'kelurahan', 'kd_kel', 'nm_kel', $regions['village']),
            ];
            if ($editing !== null) {
                if ($rm !== $editing) {
                    $this->availableNumber($db, $rm, except: $editing);
                    $this->updateMedicalRecordReferences($db, $editing, $rm);
                    $values['no_rkm_medis'] = $rm;
                }
                $patients->where('no_rkm_medis', $editing)->update($values);

                return $rm;
            }

            [$number, $settings] = $this->availableNumber($db, $rm);
            $patients->insert(['no_rkm_medis' => $rm, 'tgl_daftar' => now('Asia/Jakarta')->toDateString()] + $values);
            $this->advanceCounter($db, $counter, $number, $settings);

            return $rm;
        }, attempts: 3);
    }

    private function updateMedicalRecordReferences(Connection $db, string $previous, string $replacement): void
    {
        $sqlite = $db->getDriverName() === 'sqlite';
        $schema = $db->getSchemaBuilder();
        foreach ($schema->getTables($sqlite ? null : $db->getDatabaseName()) as $table) {
            if (! in_array($table['name'], self::RM_WITHOUT_CASCADE, true)) {
                continue;
            }

            $references = $db->table($table['name'])->where('no_rkm_medis', $previous);
            if (! $sqlite && strcasecmp($table['engine'] ?? '', 'InnoDB') !== 0) {
                if ($references->exists()) {
                    $this->fail('No. RM masih tercatat di '.$table['name'].' dan belum dapat diubah dalam satu transaksi.');
                }

                continue;
            }

            $references->update(['no_rkm_medis' => $replacement]);
        }
    }

    private function availableNumber(Connection $db, string $rm, ?string $except = null): array
    {
        $settings = $this->format->settings();
        $number = $this->format->number($rm);
        if ($this->format->format($number, $settings) !== $rm) {
            $this->fail('Format nomor rekam medis tidak sesuai. Gunakan nomor usulan terbaru.');
        }
        [$query, $numeric] = $this->numericPatients($db);
        if ($query->whereRaw("$numeric = ?", [$number])
            ->when($except !== null, fn ($query) => $query->where('no_rkm_medis', '<>', $except))
            ->lockForUpdate()->first(['no_rkm_medis']) !== null) {
            $this->fail('Nomor rekam medis sudah dipakai. Minta nomor usulan terbaru.');
        }

        return [$number, $settings];
    }

    private function advanceCounter(Connection $db, string $counter, int $number, array $settings): void
    {
        if ($number === $this->format->number($counter) + 1) {
            $db->table('set_no_rkm_medis')->where('no_rkm_medis', $counter)
                ->update(['no_rkm_medis' => str_pad((string) $number, $settings['rm_digits'], '0', STR_PAD_LEFT)]);
        }
    }

    private function counter(Connection $db, bool $lock = false): string
    {
        $rows = $db->table('set_no_rkm_medis')->when($lock, fn ($query) => $query->lockForUpdate())->pluck('no_rkm_medis');
        $value = (string) $rows->first();
        if ($rows->count() !== 1) {
            $this->fail('Nomor rekam medis belum dapat dibuat. Silakan hubungi petugas.');
        }

        return $value;
    }

    private function nextNumber(Connection $db, string $counter, array $settings): string
    {
        $next = $this->format->number($counter) + 1;
        [$query, $numeric] = $this->numericPatients($db);
        do {
            $used = (clone $query)->whereRaw("$numeric >= ?", [$next])->selectRaw("$numeric AS number")
                ->orderBy('number')->limit(500)->pluck('number');
            foreach ($used as $value) {
                if ((int) $value > $next) {
                    break 2;
                }
                if ((int) $value === $next) {
                    $next++;
                }
            }
        } while ($used->count() === 500);

        return $this->format->format($next, $settings);
    }

    private function numericPatients(Connection $db): array
    {
        $digits = "REPLACE(REPLACE(REPLACE(TRIM(no_rkm_medis), '-', ''), '.', ''), '/', '')";
        $sqlite = $db->getDriverName() === 'sqlite';
        $query = $db->table('pasien')->whereRaw("LENGTH($digits) BETWEEN 1 AND 15")
            ->whereRaw($sqlite ? "$digits NOT GLOB '*[^0-9]*'" : "$digits REGEXP '^[0-9]+$'");

        return [$query, 'CAST('.$digits.' AS '.($sqlite ? 'INTEGER' : 'UNSIGNED').')'];
    }

    private function region(Connection $db, string $table, string $id, string $name, string $value): int
    {
        $value = mb_strtoupper(trim($value));
        $existing = $db->table($table)->where($name, $value)->value($id);

        return $existing === null ? (int) $db->table($table)->insertGetId([$name => $value]) : (int) $existing;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['participant' => $message]);
    }
}
