<?php

namespace App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManageRegistrationPatients
{
    public const CHOICES = [
        'jk' => ['L' => 'Laki-laki', 'P' => 'Perempuan'],
        'gol_darah' => ['-' => '-', 'A' => 'A', 'B' => 'B', 'O' => 'O', 'AB' => 'AB'],
        'stts_nikah' => ['BELUM MENIKAH' => 'Belum Menikah', 'MENIKAH' => 'Menikah', 'JANDA' => 'Janda', 'DUDHA' => 'Duda', 'JOMBLO' => 'Jomblo'],
        'pnd' => ['-' => '-', 'TS' => 'Tidak Sekolah', 'TK' => 'TK', 'SD' => 'SD', 'SMP' => 'SMP', 'SMA' => 'SMA', 'SLTA/SEDERAJAT' => 'SLTA/Sederajat', 'D1' => 'D1', 'D2' => 'D2', 'D3' => 'D3', 'D4' => 'D4', 'S1' => 'S1', 'S2' => 'S2', 'S3' => 'S3'],
        'keluarga' => ['DIRI SENDIRI' => 'Diri Sendiri', 'AYAH' => 'Ayah', 'IBU' => 'Ibu', 'ISTRI' => 'Istri', 'SUAMI' => 'Suami', 'SAUDARA' => 'Saudara', 'ANAK' => 'Anak', 'LAIN-LAIN' => 'Lain-lain'],
    ];

    private const MASTERS = [
        'kd_pj' => ['penjab', 'kd_pj', 'png_jawab'],
        'perusahaan_pasien' => ['perusahaan_pasien', 'kode_perusahaan', 'nama_perusahaan'],
        'suku_bangsa' => ['suku_bangsa', 'id', 'nama_suku_bangsa'],
        'bahasa_pasien' => ['bahasa_pasien', 'id', 'nama_bahasa'],
        'cacat_fisik' => ['cacat_fisik', 'id', 'nama_cacat'],
    ];

    private const LENGTHS = [
        'nm_pasien' => 40, 'tmp_lahir' => 15, 'nm_ibu' => 40, 'alamat' => 200, 'no_tlp' => 40,
        'pekerjaan' => 60, 'agama' => 12, 'namakeluarga' => 50, 'pekerjaanpj' => 35, 'alamatpj' => 100,
        'province' => 30, 'regency' => 60, 'district' => 60, 'village' => 60,
        'propinsipj' => 30, 'kabupatenpj' => 60, 'kecamatanpj' => 60, 'kelurahanpj' => 60,
        'email' => 50, 'nip' => 30,
    ];

    public function __construct(private KioskPatients $patients) {}

    public function form(?string $editing): array
    {
        if ($editing === null) {
            return [
                'no_rkm_medis' => $this->patients->suggestedNumber(), 'jk' => '', 'kd_pj' => '',
                'gol_darah' => '-', 'stts_nikah' => 'BELUM MENIKAH', 'pnd' => '-', 'keluarga' => 'DIRI SENDIRI',
                'perusahaan_pasien' => '-', 'suku_bangsa' => '1', 'bahasa_pasien' => '1', 'cacat_fisik' => '1',
            ] + array_fill_keys(array_keys($this->rules()), '');
        }
        $row = DB::connection('khanza')->table('pasien as patient')
            ->leftJoin('propinsi as p', 'p.kd_prop', '=', 'patient.kd_prop')
            ->leftJoin('kabupaten as b', 'b.kd_kab', '=', 'patient.kd_kab')
            ->leftJoin('kecamatan as c', 'c.kd_kec', '=', 'patient.kd_kec')
            ->leftJoin('kelurahan as l', 'l.kd_kel', '=', 'patient.kd_kel')
            ->where('patient.no_rkm_medis', $editing)
            ->first(['patient.*', 'p.nm_prop as province', 'b.nm_kab as regency', 'c.nm_kec as district', 'l.nm_kel as village']);
        if ($row === null) {
            throw ValidationException::withMessages(['patient' => 'Pasien tidak ditemukan.']);
        }

        return array_intersect_key((array) $row, $this->rules());
    }

    public function options(): array
    {
        $options = self::CHOICES;
        foreach (self::MASTERS as $field => [$table, $key, $label]) {
            $options[$field] = DB::connection('khanza')->table($table)->orderBy($label)->pluck($label, $key)->all();
        }

        return $options;
    }

    public function save(array $input, ?string $editing): string
    {
        if ($editing !== null) {
            $input['no_rkm_medis'] = $editing;
        }
        $input = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $input);
        $form = Validator::make($input, $this->rules(), [], [
            'no_rkm_medis' => 'No. Rekam Medis', 'nm_pasien' => 'nama pasien', 'no_ktp' => 'NIK',
            'tgl_lahir' => 'tanggal lahir', 'jk' => 'jenis kelamin', 'kd_pj' => 'jenis bayar', 'no_peserta' => 'nomor kartu',
        ])->validate();
        $today = now('Asia/Jakarta');
        $age = CarbonImmutable::parse($form['tgl_lahir'], 'Asia/Jakarta')->diff($today);
        $regions = [];
        foreach (['province', 'regency', 'district', 'village'] as $field) {
            $regions[$field] = ($form[$field] ?? '') ?: '-';
        }
        $rm = $form['no_rkm_medis'];
        unset($form['no_rkm_medis']);
        $form['no_ktp'] = $form['no_ktp'] ?? '';
        $form['no_peserta'] = $form['no_peserta'] ?? '';
        $form['umur'] = "{$age->y} Th {$age->m} Bl {$age->d} Hr";
        $form['namakeluarga'] = ($form['namakeluarga'] ?? '') ?: $form['nm_pasien'];
        $form['alamatpj'] = ($form['alamatpj'] ?? '') ?: mb_substr($form['alamat'] ?? '', 0, 100);
        foreach (['propinsipj' => 'province', 'kabupatenpj' => 'regency', 'kecamatanpj' => 'district', 'kelurahanpj' => 'village'] as $guard => $region) {
            $form[$guard] = ($form[$guard] ?? '') ?: $regions[$region];
        }
        foreach (self::LENGTHS as $field => $length) {
            $form[$field] ??= '-';
        }
        $form = array_diff_key($form, $regions);

        return $this->patients->writeManual($rm, $editing, $form, $regions);
    }

    private function rules(): array
    {
        $rules = [
            'no_rkm_medis' => ['required', 'string', 'max:15'],
            'no_ktp' => ['nullable', 'regex:/^(?:[0-9]{16}|-|0)$/D'],
            'no_peserta' => ['nullable', 'regex:/^(?:[0-9]{13}|-|0)$/D'],
            'tgl_lahir' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Jakarta')->toDateString()],
        ];
        foreach (self::LENGTHS as $field => $length) {
            $rules[$field] = [$field === 'nm_pasien' ? 'required' : 'nullable', 'string', 'max:'.$length];
        }
        foreach (self::CHOICES as $field => $choices) {
            $rules[$field] = ['required', Rule::in(array_keys($choices))];
        }
        foreach (self::MASTERS as $field => [$table, $key]) {
            $rules[$field] = ['required', Rule::exists('khanza.'.$table, $key)];
        }

        return $rules;
    }

    /** @param list<string> $records */
    public function delete(array $records): void
    {
        $db = DB::connection('khanza');
        $db->transaction(function () use ($db, $records): void {
            $patients = $db->table('pasien')->whereIn('no_rkm_medis', $records);
            if ((clone $patients)->orderBy('no_rkm_medis')->lockForUpdate()->pluck('no_rkm_medis')->count() !== count($records)) {
                throw ValidationException::withMessages(['patient' => 'Sebagian pasien sudah tidak ditemukan.']);
            }
            $related = $db->table('reg_periksa')->whereIn('no_rkm_medis', $records)->exists();
            if (! $related && $db->getDriverName() !== 'sqlite') {
                $references = $db->table('information_schema.KEY_COLUMN_USAGE')
                    ->where('REFERENCED_TABLE_SCHEMA', $db->getDatabaseName())->where('REFERENCED_TABLE_NAME', 'pasien')
                    ->where('REFERENCED_COLUMN_NAME', 'no_rkm_medis')
                    ->selectRaw('TABLE_SCHEMA as related_schema, TABLE_NAME as related_table, COLUMN_NAME as related_column')->distinct()->get();
                $related = $references->contains(fn (object $reference): bool => $db->table($reference->related_schema.'.'.$reference->related_table)
                    ->whereIn($reference->related_column, $records)->exists());
            } elseif (! $related) {
                $schema = $db->getSchemaBuilder();
                $related = collect($schema->getTables())->contains(fn (array $table): bool => collect($schema->getForeignKeys($table['name']))
                    ->contains(fn (array $fk): bool => $fk['foreign_table'] === 'pasien' && in_array('no_rkm_medis', $fk['foreign_columns'], true)
                        && $db->table($table['name'])->whereIn($fk['columns'][array_search('no_rkm_medis', $fk['foreign_columns'], true)], $records)->exists()));
            }
            if ($related) {
                throw ValidationException::withMessages(['patient' => 'Pasien memiliki riwayat atau data terkait di Khanza dan tidak dapat dihapus.']);
            }
            $patients->delete();
        }, attempts: 3);
    }
}
