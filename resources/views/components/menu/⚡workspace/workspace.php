<?php

use App\Actions\CpptCatalog;
use App\Actions\KhanzaMenu;
use Flux\Flux;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Locked]
    public string $menu;

    public string $search = '';

    public string $date = '';

    private const MEDICINES_PER_LOAD = 80;

    #[Locked]
    public int $medicineLimit = self::MEDICINES_PER_LOAD;

    #[Locked]
    public ?string $selectedMedicineCode = null;

    #[Locked]
    public ?array $pendingMedicine = null;

    public function mount(string $menu): void
    {
        $this->menu = $menu;
        $this->date = now('Asia/Jakarta')->toDateString();
    }

    public function hydrate(): void
    {
        $this->authorizeMenu();
    }

    private function authorizeMenu(): void
    {
        abort_unless(isset(app(KhanzaMenu::class)->visible(auth()->user())[$this->menu]), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'date'], true)) {
            $this->reset('medicineLimit');
            $this->resetPage();
        }
    }

    public function loadMoreMedicines(): void
    {
        $this->authorizeMenu();
        abort_unless($this->menu === 'obat-alkes-bhp', 404);
        if ($this->rows?->hasMorePages()) {
            $this->medicineLimit += self::MEDICINES_PER_LOAD;
            unset($this->rows);
        }
    }

    public function refreshMedicines(CpptCatalog $catalog): void
    {
        $this->authorizeMenu();
        abort_unless($this->menu === 'obat-alkes-bhp', 404);

        $catalog->refreshMedicineCatalogs();
        unset($this->rows);
    }

    public function selectMedicine(string $code): void
    {
        $this->authorizeMenu();
        abort_unless($this->menu === 'obat-alkes-bhp' && mb_strlen($code) <= 15, 404);
        try {
            $medicine = DB::connection('khanza')->table('databarang')->where('kode_brng', $code)->first();
        } catch (QueryException) {
            $this->addError('selectedMedicine', 'Detail barang Khanza sementara tidak dapat dimuat.');

            return;
        }

        if ($medicine === null) {
            $this->addError('selectedMedicine', 'Barang sudah tidak tersedia di Khanza.');

            return;
        }

        $this->resetValidation('selectedMedicine');
        $this->selectedMedicineCode = $medicine->kode_brng;
        $this->pendingMedicine = null;
        $this->dispatch('medicine-picked', fields: (array) $medicine);
    }

    public function submitMedicine(array $fields, bool $replace, CpptCatalog $catalog): void
    {
        $this->authorizeMedicineWrite();
        $this->pendingMedicine = null;
        $rules = [
            'kode_brng' => ['required', 'string', 'max:15'],
            'nama_brng' => ['required', 'string', 'max:80'],
            'letak_barang' => ['nullable', 'string', 'max:100'],
            'expire' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
        ];
        foreach ([
            'kode_satbesar' => ['kodesatuan', 'kode_sat', 4],
            'kode_sat' => ['kodesatuan', 'kode_sat', 4],
            'kdjns' => ['jenis', 'kdjns', 4],
            'kode_industri' => ['industrifarmasi', 'kode_industri', 5],
            'kode_kategori' => ['kategori_barang', 'kode', 4],
            'kode_golongan' => ['golongan_barang', 'kode', 4],
        ] as $field => [$table, $column, $limit]) {
            $rules[$field] = ['bail', $field === 'kode_satbesar' ? 'required' : 'nullable', 'string', 'max:'.$limit, Rule::exists('khanza.'.$table, $column)];
        }
        foreach (['dasar', 'isi', 'kapasitas', 'h_beli', 'ralan', 'beliluar', 'jualbebas', 'karyawan', 'stokminimal', 'kelas1', 'kelas2', 'kelas3', 'utama', 'vip', 'vvip'] as $field) {
            $rules[$field] = [in_array($field, ['dasar', 'isi', 'kapasitas'], true) ? 'required' : 'nullable', 'numeric', 'min:0', 'max:1000000000000'];
        }
        $input = [];
        foreach (array_keys($rules) as $field) {
            $value = $fields[$field] ?? null;
            $input[$field] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }
        $validator = Validator::make($input, $rules);
        if ($validator->fails()) {
            Flux::toast(heading: 'Periksa data barang', text: $validator->errors()->first(), variant: 'danger');

            return;
        }
        $values = $validator->validated();
        if ($replace) {
            if ($values['kode_brng'] !== $this->selectedMedicineCode) {
                Flux::toast(heading: 'Periksa kode barang', text: 'Pilih barang dari tabel dan gunakan kode barang yang sama untuk Ganti.', variant: 'danger');

                return;
            }
            $this->pendingMedicine = $values;
            $this->modal('confirm-medicine-replace')->show();

            return;
        }

        $this->writeMedicine($values, false, $catalog);
    }

    public function replaceMedicine(CpptCatalog $catalog): void
    {
        $this->authorizeMedicineWrite();
        if ($this->pendingMedicine === null) {
            return;
        }

        if ($this->writeMedicine($this->pendingMedicine, true, $catalog)) {
            $this->cancelMedicineReplace();
            $this->modal('confirm-medicine-replace')->close();
        }
    }

    public function cancelMedicineReplace(): void
    {
        $this->pendingMedicine = null;
    }

    private function authorizeMedicineWrite(): void
    {
        $this->authorizeMenu();
        abort_unless($this->menu === 'obat-alkes-bhp', 404);
    }

    private function writeMedicine(array $values, bool $replace, CpptCatalog $catalog): bool
    {
        $db = DB::connection('khanza');
        $code = $values['kode_brng'];
        try {
            $written = $db->transaction(function () use ($db, $code, $values, $replace): bool {
                $item = $db->table('databarang')->where('kode_brng', $code);
                $existing = (clone $item)->lockForUpdate()->first(['kode_brng']);
                if ($replace) {
                    if ($existing === null) {
                        return false;
                    }
                    unset($values['kode_brng']);
                    $item->update($values);
                } else {
                    if ($existing !== null) {
                        return false;
                    }
                    $db->table('databarang')->insert($values + ['status' => '1']);
                }

                return true;
            }, attempts: 3);
        } catch (QueryException $exception) {
            report($exception);
            Flux::toast(heading: 'Barang gagal disimpan', text: 'Periksa kode, satuan, dan referensi barang di Khanza.', variant: 'danger');

            return false;
        }
        if (! $written) {
            Flux::toast(heading: 'Periksa kode barang', text: $replace ? 'Barang sudah tidak tersedia.' : 'Kode barang sudah terdaftar. Pilih barang lalu gunakan Ganti.', variant: 'danger');

            return false;
        }

        $catalog->refreshMedicineCatalogs();
        unset($this->rows);
        $this->selectedMedicineCode = $code;
        Flux::toast(heading: $replace ? 'Barang diperbarui' : 'Barang tersimpan', text: $values['nama_brng'], variant: 'success');

        return true;
    }

    #[Computed]
    public function medicineOptions(): array
    {
        $this->authorizeMenu();
        abort_unless($this->menu === 'obat-alkes-bhp', 404);
        $db = DB::connection('khanza');
        $options = [];

        foreach ([
            'unit' => ['kodesatuan', 'kode_sat', 'satuan'],
            'type' => ['jenis', 'kdjns', 'nama'],
            'industry' => ['industrifarmasi', 'kode_industri', 'nama_industri'],
            'category' => ['kategori_barang', 'kode', 'nama'],
            'group' => ['golongan_barang', 'kode', 'nama'],
        ] as $key => [$table, $code, $label]) {
            try {
                $options[$key] = $db->table($table)->orderBy($label)->pluck($label, $code)->all();
            } catch (QueryException) {
                $options[$key] = [];
            }
        }

        return $options;
    }

    #[Computed]
    public function columns(): array
    {
        return match ($this->menu) {
            'obat-alkes-bhp' => ['kode_brng' => 'Kode', 'nama_brng' => 'Nama Barang', 'kode_sat' => 'Satuan', 'kdjns' => 'Jenis', 'stokminimal' => 'Stok Minimal', 'status' => 'Status'],
            'user' => ['username' => 'ID User', 'dokter' => 'Dokter', 'petugas' => 'Petugas', 'pegawai_admin' => 'Administrasi Pegawai', 'obat' => 'Obat', 'stok_opname_obat' => 'Stok Opname'],
            'dokter' => ['kd_dokter' => 'Kode', 'nm_dokter' => 'Nama Dokter', 'kd_sps' => 'Spesialisasi', 'status' => 'Status'],
            'petugas' => ['nip' => 'NIP', 'nama' => 'Nama Petugas', 'kd_jbtn' => 'Jabatan', 'status' => 'Status'],
            'pegawai' => ['nik' => 'NIK Pegawai', 'nama' => 'Nama Pegawai', 'jbtn' => 'Jabatan', 'departemen' => 'Departemen', 'stts_aktif' => 'Status'],
            'rekap-obat' => ['kode_brng' => 'Kode', 'nama_brng' => 'Nama Obat', 'nm_poli' => 'Poli', 'total_qty' => 'Total Qty'],
            'rekap-pasien' => ['status_lanjut' => 'Jenis Rawat', 'nm_poli' => 'Poli', 'total_pasien' => 'Pasien Unik', 'total_kunjungan' => 'Kunjungan'],
            default => [],
        };
    }

    #[Computed]
    public function rows(): ?Paginator
    {
        $this->authorizeMenu();
        $search = trim($this->search);
        if (mb_strlen($search) > 100 || (in_array($this->menu, ['rekap-obat', 'rekap-pasien'], true)
            && validator(['date' => $this->date], ['date' => ['required', 'date_format:Y-m-d']])->fails())) {
            return new Paginator([], 25);
        }

        try {
            if ($this->menu === 'obat-alkes-bhp') {
                $matches = [];
                foreach (app(CpptCatalog::class)->medicineMaster() as $medicine) {
                    if ($search !== '' && mb_stripos($medicine['kode_brng'], $search) === false
                        && mb_stripos((string) $medicine['nama_brng'], $search) === false) {
                        continue;
                    }
                    $matches[] = (object) $medicine;
                    if (count($matches) > $this->medicineLimit) {
                        break;
                    }
                }

                return new Paginator($matches, $this->medicineLimit);
            }

            $db = DB::connection('khanza');
            $columns = array_keys($this->columns);
            $base = match ($this->menu) {
                'dokter' => $db->table('dokter')->select($columns),
                'petugas' => $db->table('petugas')->select($columns),
                'pegawai' => $db->table('pegawai')->select($columns),
                'user' => $db->table('user')->select(array_slice($columns, 1))
                    ->selectRaw('CAST(AES_DECRYPT(id_user, ?) AS CHAR) as username', [config('simrs.khanza_auth.identifier_key')]),
                'rekap-obat' => $db->table('detail_pemberian_obat as item')
                    ->join('reg_periksa as visit', 'visit.no_rawat', '=', 'item.no_rawat')
                    ->leftJoin('databarang as medicine', 'medicine.kode_brng', '=', 'item.kode_brng')
                    ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'visit.kd_poli')
                    ->where('item.tgl_perawatan', $this->date)
                    ->groupBy('item.kode_brng', 'medicine.nama_brng', 'clinic.nm_poli')
                    ->select('item.kode_brng', 'medicine.nama_brng', 'clinic.nm_poli')->selectRaw('SUM(item.jml) as total_qty'),
                'rekap-pasien' => $db->table('reg_periksa as visit')
                    ->leftJoin('poliklinik as clinic', 'clinic.kd_poli', '=', 'visit.kd_poli')
                    ->where('visit.tgl_registrasi', $this->date)->where('visit.stts', '<>', 'Batal')
                    ->groupBy('visit.status_lanjut', 'clinic.nm_poli')
                    ->select('visit.status_lanjut', 'clinic.nm_poli')
                    ->selectRaw('COUNT(DISTINCT visit.no_rkm_medis) as total_pasien, COUNT(*) as total_kunjungan'),
            };

            $query = $db->query()->fromSub($base, 'records');
            $searchColumns = array_slice($columns, 0, $this->menu === 'user' ? 1 : 2);
            if ($search !== '') {
                $query->where(function (Builder $matches) use ($searchColumns, $search): void {
                    foreach ($searchColumns as $column) {
                        $matches->orWhereLike($column, '%'.$search.'%');
                    }
                });
            }

            foreach ($columns as $column) {
                $query->orderBy($column);
            }

            return $query->simplePaginate(25);
        } catch (QueryException) {
            return null;
        }
    }
};
