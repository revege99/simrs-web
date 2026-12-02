<?php

use App\Actions\KhanzaMenu;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    private const FIELDS = [
        'Identitas' => [
            'nik' => ['NIK Pegawai', 20], 'nama' => ['Nama Pegawai', 50], 'jk' => ['Jenis Kelamin', ['Pria', 'Wanita']],
            'tmp_lahir' => ['Tempat Lahir', 20], 'tgl_lahir' => ['Tanggal Lahir', 'date'], 'alamat' => ['Alamat', 60],
            'kota' => ['Kota', 20], 'no_ktp' => ['No. KTP', 20], 'npwp' => ['NPWP', 15],
            'pendidikan' => ['Pendidikan', ['table' => 'pendidikan', 'column' => 'tingkat']],
        ],
        'Kepegawaian' => [
            'jbtn' => ['Jabatan', 25], 'jnj_jabatan' => ['Jenjang Jabatan', ['table' => 'jnj_jabatan', 'column' => 'kode']],
            'kode_kelompok' => ['Kelompok Jabatan', ['table' => 'kelompok_jabatan', 'column' => 'kode_kelompok']],
            'kode_resiko' => ['Risiko Kerja', ['table' => 'resiko_kerja', 'column' => 'kode_resiko']],
            'kode_emergency' => ['Indeks Emergency', ['table' => 'emergency_index', 'column' => 'kode_emergency']],
            'departemen' => ['Departemen', ['table' => 'departemen', 'column' => 'dep_id']],
            'indexins' => ['Indeks Insentif', ['table' => 'departemen', 'column' => 'dep_id']],
            'bidang' => ['Bidang', ['table' => 'bidang', 'column' => 'nama']],
            'stts_aktif' => ['Status Aktif', ['AKTIF', 'CUTI', 'KELUAR', 'TENAGA LUAR']],
            'stts_kerja' => ['Status Kerja', ['table' => 'stts_kerja', 'column' => 'stts']],
            'mulai_kerja' => ['Mulai Kerja', 'date'], 'mulai_kontrak' => ['Mulai Kontrak', 'date'],
            'ms_kerja' => ['Masa Kerja', ['<1', 'PT', 'FT>1']], 'wajibmasuk' => ['Wajib Masuk', 'tiny'],
            'cuti_diambil' => ['Cuti Diambil', 'integer'],
        ],
        'Penggajian' => [
            'stts_wp' => ['Status Wajib Pajak', ['table' => 'stts_wp', 'column' => 'stts']], 'bpd' => ['Bank', ['table' => 'bank', 'column' => 'namabank']],
            'rekening' => ['No. Rekening', 25], 'gapok' => ['Gaji Pokok', 'decimal'], 'dankes' => ['Dana Kesehatan', 'decimal'],
            'pengurang' => ['Pengurang', 'decimal'], 'indek' => ['Indeks', 'tiny'],
        ],
    ];

    public string $tab = 'input';

    public string $search = '';

    public array $form = [];

    #[Locked]
    public ?string $selected = null;

    public function boot(KhanzaMenu $menus): void
    {
        abort_unless(isset($menus->visible(auth()->user())['pegawai']), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage('employeeMasterPage');
    }

    public function selectEmployee(string $nik): void
    {
        $fields = array_merge(...array_values(self::FIELDS));
        $employee = DB::connection('khanza')->table('pegawai')->where('nik', $nik)->first(array_keys($fields));
        abort_if($employee === null, 404);
        $this->selected = $employee->nik;
        $this->form = (array) $employee;
        $this->tab = 'input';
        $this->resetValidation();
    }

    public function newEmployee(): void
    {
        $this->reset(['form', 'selected']);
        $this->resetValidation();
    }

    public function saveEmployee(): void
    {
        $fields = array_merge(...array_values(self::FIELDS));
        $labels = $rules = $input = [];
        foreach ($fields as $key => [$label, $type]) {
            $labels[$key] = $label;
            $value = $this->form[$key] ?? null;
            $input[$key] = is_string($value) ? trim($value) : $value;
            $rules[$key] = match (true) {
                is_int($type) => ['string', 'max:'.$type],
                is_array($type) => isset($type['table']) ? ['string', Rule::exists('khanza.'.$type['table'], $type['column'])] : [Rule::in($type)],
                $type === 'date' => ['date_format:Y-m-d', 'after_or_equal:1000-01-01'],
                $type === 'tiny' => ['integer', 'min:0', 'max:127'],
                $type === 'integer' => ['integer', 'min:0', 'max:2147483647'],
                default => ['numeric', 'min:0', 'max:1000000000000'],
            };
            array_unshift($rules[$key], $key === 'mulai_kontrak' ? 'nullable' : 'required');
        }
        if ($input['mulai_kontrak'] === '') {
            $input['mulai_kontrak'] = null;
        }
        $validator = Validator::make($input, $rules, attributes: $labels);
        if ($validator->fails()) {
            Flux::toast(heading: 'Periksa data pegawai', text: $validator->errors()->first(), variant: 'danger');

            return;
        }
        $data = $validator->validated();
        $db = DB::connection('khanza');
        $nik = $data['nik'];
        try {
            $saved = $db->transaction(function () use ($db, $nik, $data): bool {
                $row = $db->table('pegawai')->where('nik', $nik);
                $exists = (clone $row)->lockForUpdate()->first(['nik']) !== null;
                if ($this->selected === null && ! $exists) {
                    $db->table('pegawai')->insert($data);
                } elseif ($this->selected === $nik && $exists) {
                    unset($data['nik']);
                    $row->update($data);
                } else {
                    return false;
                }

                return true;
            }, attempts: 3);
        } catch (QueryException) {
            $saved = false;
        }
        if (! $saved) {
            Flux::toast(heading: 'Pegawai gagal disimpan', text: 'Periksa NIK dan referensi pegawai di Khanza.', variant: 'danger');

            return;
        }
        $this->selected = $nik;
        Flux::toast(heading: 'Pegawai tersimpan', text: $data['nama'], variant: 'success');
    }

    public function render(): View
    {
        abort_unless(in_array($this->tab, ['input', 'data'], true), 404);
        $db = DB::connection('khanza');
        $fields = self::FIELDS;
        $rows = null;
        $options = [];
        $unavailable = false;
        try {
            if ($this->tab === 'data') {
                $term = '%'.mb_substr(trim($this->search), 0, 100).'%';
                $rows = $db->table('pegawai')->where(fn ($query) => $query->where('nik', 'like', $term)->orWhere('nama', 'like', $term))
                    ->orderBy('nama')->orderBy('nik')->simplePaginate(30, ['nik', 'nama', 'jk', 'jbtn', 'departemen', 'stts_aktif'], 'employeeMasterPage');
            } else {
                foreach (array_merge(...array_values($fields)) as $key => [, $type]) {
                    if (! is_array($type)) {
                        continue;
                    }
                    $options[$key] = isset($type['table'])
                        ? $db->table($type['table'])->orderBy($type['column'])->pluck($type['column'], $type['column'])->all()
                        : array_combine($type, $type);
                }
            }
        } catch (QueryException) {
            $unavailable = true;
        }

        return $this->view(compact('fields', 'rows', 'options', 'unavailable'));
    }
};
