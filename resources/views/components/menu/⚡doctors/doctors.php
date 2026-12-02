<?php

use App\Actions\KhanzaMenu;
use Flux\Flux;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    private const FIELDS = [
        'nm_dokter' => 50, 'tmp_lahir' => 20, 'agama' => 12, 'almt_tgl' => 60, 'no_telp' => 13,
        'email' => 70, 'alumni' => 60, 'no_ijn_praktek' => 120, 'user_key' => 225, 'pass_icare' => 225,
    ];

    #[Locked]
    public ?string $selected = null;

    #[Locked]
    public ?array $pending = null;

    public array $form = [];

    public string $search = '';

    #[Locked]
    public bool $employeePickerOpen = false;

    public string $employeeSearch = '';

    #[Locked]
    public string $menu = 'dokter';

    public array $checked = [];

    #[Locked]
    public array $pendingDeletion = [];

    public function mount(string $menu = 'dokter'): void
    {
        abort_unless(in_array($menu, ['dokter', 'petugas'], true), 404);
        $this->menu = $menu;
        $this->authorizeMenu();
    }

    public function hydrate(): void
    {
        $this->authorizeMenu();
    }

    private function authorizeMenu(): void
    {
        abort_unless(isset(app(KhanzaMenu::class)->visible(auth()->user())[$this->menu]), 403);
    }

    private function columns(): array
    {
        $columns = [
            'kd_dokter' => 'nip', 'nm_dokter' => 'nama', 'gol_drh' => 'gol_darah',
            'almt_tgl' => 'alamat', 'kd_sps' => 'kd_jbtn',
        ];

        return $this->menu === 'petugas' ? $columns : [];
    }

    private function fieldNames(): array
    {
        return $this->menu === 'dokter' ? self::FIELDS : array_diff_key(self::FIELDS, array_flip(['alumni', 'no_ijn_praktek', 'user_key', 'pass_icare']));
    }

    private function selectedColumns(array $fields): array
    {
        $columns = $this->columns();

        return array_map(fn (string $field): string => isset($columns[$field]) ? $columns[$field].' as '.$field : $field, $fields);
    }

    public function pickDoctor(string $code): void
    {
        $db = DB::connection('khanza');
        $fields = array_diff(array_keys($this->fieldNames()), ['pass_icare']);
        $doctor = $db->table($this->menu)->where($this->columns()['kd_dokter'] ?? 'kd_dokter', $code)
            ->first($this->selectedColumns(['kd_dokter', 'jk', 'tgl_lahir', 'gol_drh', 'stts_nikah', 'kd_sps', ...$fields]));
        abort_if($doctor === null, 404);

        $this->selected = $doctor->kd_dokter;
        $this->form = (array) $doctor;
        $this->form['tgl_lahir'] = $doctor->tgl_lahir === '0000-00-00' ? null : $doctor->tgl_lahir;
        if ($this->menu === 'dokter') {
            $this->form['kode_prefix'] = $db->table('maping_dokter_kode')->where('kd_dokter', $code)->value('kode_prefix');
        }
        $this->pending = null;
        $this->resetValidation();
        $this->dispatch('doctor-form-open');
    }

    public function openEmployeePicker(): void
    {
        $this->reset('employeeSearch');
        $this->resetPage('employeePage');
        $this->employeePickerOpen = true;
        $this->modal('doctor-employee-picker')->show();
    }

    public function closeEmployeePicker(): void
    {
        $this->employeePickerOpen = false;
    }

    public function updatedEmployeeSearch(): void
    {
        $this->resetPage('employeePage');
    }

    public function pickEmployee(string $code): void
    {
        abort_unless($this->employeePickerOpen && mb_strlen($code) <= 20, 404);
        $employee = $this->availableEmployees()->where('nik', $code)->first(['nik', 'nama', 'jk', 'tmp_lahir', 'tgl_lahir', 'alamat']);
        abort_if($employee === null, 404);

        if ($this->selected !== null) {
            $this->reset(['form', 'selected', 'pending']);
        }
        $this->form['kd_dokter'] = $employee->nik;
        $this->form['nm_dokter'] = mb_substr((string) $employee->nama, 0, 50);
        $this->form['jk'] = match ($employee->jk) {
            'Pria' => 'L',
            'Wanita' => 'P',
            default => null,
        };
        $this->form['tmp_lahir'] = $employee->tmp_lahir;
        $this->form['tgl_lahir'] = $employee->tgl_lahir === '0000-00-00' ? null : $employee->tgl_lahir;
        $this->form['almt_tgl'] = $employee->alamat;
        $this->resetValidation();
        $this->closeEmployeePicker();
        $this->modal('doctor-employee-picker')->close();
        $this->dispatch('doctor-form-open');
    }

    private function availableEmployees(): Builder
    {
        return DB::connection('khanza')->table('pegawai')->whereNotExists(
            fn (Builder $query) => $query->from($this->menu)->whereColumn($this->menu.'.'.($this->columns()['kd_dokter'] ?? 'kd_dokter'), 'pegawai.nik')
        );
    }

    public function save(): void
    {
        if ($this->selected === null && ($data = $this->validatedForm()) !== null) {
            $this->persist($data, false);
        }
    }

    public function confirmReplace(): void
    {
        abort_if($this->selected === null, 422);
        $this->pending = $this->validatedForm();
        if ($this->pending !== null) {
            $this->modal('confirm-doctor-replace')->show();
        }
    }

    public function cancelReplace(): void
    {
        $this->pending = null;
    }

    public function replace(): void
    {
        if ($this->selected !== null && $this->pending !== null && $this->persist($this->pending, true)) {
            $this->cancelReplace();
            $this->modal('confirm-doctor-replace')->close();
        }
    }

    public function confirmDelete(): void
    {
        $this->pendingDeletion = validator(['codes' => $this->checked], [
            'codes' => ['required', 'array', 'list', 'max:100'],
            'codes.*' => ['required', 'string', 'max:20', 'distinct'],
        ])->validate()['codes'];
        $this->resetValidation('deletion');
        $this->modal('confirm-staff-delete')->show();
    }

    public function cancelDelete(): void
    {
        $this->reset('pendingDeletion');
        $this->resetValidation('deletion');
    }

    public function deleteSelected(): void
    {
        abort_if($this->pendingDeletion === [], 422);
        $db = DB::connection('khanza');
        $key = $this->columns()['kd_dokter'] ?? 'kd_dokter';
        try {
            $db->transaction(function () use ($db, $key): void {
                $rows = $db->table($this->menu)->whereIn($key, $this->pendingDeletion)->orderBy($key);
                $codes = (clone $rows)->lockForUpdate()->pluck($key)->all();
                if (count($codes) !== count($this->pendingDeletion)) {
                    throw ValidationException::withMessages(['deletion' => 'Daftar sudah berubah. Pilih ulang data yang akan dihapus.']);
                }
                if (in_array($db->getDriverName(), ['mariadb', 'mysql'], true)) {
                    $references = $db->table('information_schema.KEY_COLUMN_USAGE')
                        ->where('REFERENCED_TABLE_SCHEMA', $db->getDatabaseName())
                        ->where('REFERENCED_TABLE_NAME', $this->menu)->where('REFERENCED_COLUMN_NAME', $key)
                        ->get(['TABLE_SCHEMA', 'TABLE_NAME', 'COLUMN_NAME']);
                    foreach ($references as $reference) {
                        if ($db->table($reference->TABLE_SCHEMA.'.'.$reference->TABLE_NAME)->whereIn($reference->COLUMN_NAME, $codes)->exists()) {
                            throw ValidationException::withMessages(['deletion' => 'Data masih dipakai di Khanza. Penghapusan dibatalkan untuk menjaga data terkait.']);
                        }
                    }
                }
                $rows->delete();
                if ($this->menu === 'dokter') {
                    $db->table('maping_dokter_kode')->whereIn('kd_dokter', $codes)->delete();
                }
            }, attempts: 3);
        } catch (ValidationException $exception) {
            $this->addError('deletion', $exception->validator->errors()->first());

            return;
        } catch (QueryException) {
            $this->addError('deletion', 'Data belum dapat dihapus. Periksa apakah masih dipakai di Khanza.');

            return;
        }
        if (in_array($this->selected, $this->pendingDeletion, true)) {
            $this->reset(['selected', 'form', 'pending']);
        }
        $this->reset('checked');
        $this->cancelDelete();
        $this->modal('confirm-staff-delete')->close();
        Flux::toast(heading: 'Data dihapus', text: 'Data terpilih berhasil dihapus dari master.', variant: 'danger');
    }

    private function validatedForm(): ?array
    {
        $rules = [
            'kd_dokter' => ['required', 'string', 'max:20', Rule::exists('khanza.pegawai', 'nik')],
            'kd_sps' => $this->menu === 'dokter'
                ? ['required', 'string', 'max:5', Rule::exists('khanza.spesialis', 'kd_sps')]
                : ['required', 'string', 'max:4', Rule::exists('khanza.jabatan', 'kd_jbtn')],
            'jk' => ['nullable', Rule::in(['L', 'P'])],
            'tgl_lahir' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'gol_drh' => ['nullable', Rule::in(['A', 'B', 'AB', 'O', '-'])],
            'stts_nikah' => ['nullable', Rule::in(['BELUM MENIKAH', 'MENIKAH', 'JANDA', 'DUDHA', 'JOMBLO'])],
            'kode_prefix' => ['nullable', 'string', 'max:4', 'regex:/\A[A-Za-z0-9]+\z/'],
        ];
        if ($this->menu === 'petugas') {
            unset($rules['kode_prefix']);
        }
        foreach ($this->fieldNames() as $field => $length) {
            $rules[$field] = [$field === 'nm_dokter' ? 'required' : 'nullable', 'string', 'max:'.$length];
        }
        $data = array_fill_keys(array_keys($rules), null);
        foreach (array_intersect_key($this->form, $rules) as $key => $value) {
            $value = is_string($value) && $key !== 'pass_icare' ? trim($value) : $value;
            $data[$key] = $value === '' ? null : $value;
        }
        $validator = Validator::make($data, $rules, [
            'kode_prefix.max' => 'Prefix maksimal 4 karakter agar nomor registrasi muat di Khanza.',
            'kode_prefix.regex' => 'Prefix hanya boleh berisi huruf dan angka.',
            'kd_dokter.exists' => 'Pilih kode dokter yang terdaftar di master Pegawai.',
        ], [
            'kd_dokter' => $this->menu === 'dokter' ? 'kode dokter' : 'NIP',
            'nm_dokter' => 'nama '.$this->menu,
            'kd_sps' => $this->menu === 'dokter' ? 'spesialis' : 'jabatan',
            'tgl_lahir' => 'tanggal lahir',
        ]);
        if ($validator->fails()) {
            Flux::toast(heading: 'Periksa data '.$this->menu, text: $validator->errors()->first(), variant: 'danger');

            return null;
        }

        return $validator->validated();
    }

    private function persist(array $data, bool $replace): bool
    {
        $db = DB::connection('khanza');
        $code = $data['kd_dokter'];
        $prefix = $data['kode_prefix'] ?? null;
        unset($data['kode_prefix'], $data['kd_dokter']);
        $data['email'] ??= '';
        $key = $this->columns()['kd_dokter'] ?? 'kd_dokter';
        foreach ($this->columns() as $field => $column) {
            if (array_key_exists($field, $data)) {
                $data[$column] = $data[$field];
                unset($data[$field]);
            }
        }
        try {
            $db->transaction(function () use ($db, $replace, $code, $prefix, $data, $key): void {
                $doctor = $db->table($this->menu)->where($key, $code);
                $exists = (clone $doctor)->lockForUpdate()->first([$key]) !== null;
                if ($replace) {
                    if (! $exists || $code !== $this->selected) {
                        throw ValidationException::withMessages(['doctor' => 'Pilih ulang '.$this->menu.' yang ingin diubah.']);
                    }
                    if (($data['pass_icare'] ?? null) === null) {
                        unset($data['pass_icare']);
                    }
                    $doctor->update($data);
                } else {
                    if ($exists) {
                        throw ValidationException::withMessages(['doctor' => 'Kode sudah ada. Pilih barisnya untuk mengubah data.']);
                    }
                    $db->table($this->menu)->insert($data + [$key => $code, 'status' => '1']);
                }
                if ($this->menu === 'petugas') {
                    return;
                }
                if ($prefix === null) {
                    $db->table('maping_dokter_kode')->where('kd_dokter', $code)->delete();
                } else {
                    $db->table('maping_dokter_kode')->upsert([['kd_dokter' => $code, 'kode_prefix' => $prefix]], ['kd_dokter'], ['kode_prefix']);
                }
            }, attempts: 3);
        } catch (ValidationException $exception) {
            Flux::toast(heading: 'Periksa data '.$this->menu, text: $exception->validator->errors()->first(), variant: 'danger');

            return false;
        } catch (QueryException) {
            Flux::toast(heading: 'Penyimpanan gagal', text: 'Periksa kode dan referensi '.$this->menu.' di Khanza.', variant: 'danger');

            return false;
        }
        $this->pickDoctor($code);
        Flux::toast(heading: ucfirst($this->menu).($replace ? ' diperbarui' : ' tersimpan'), text: $data[$this->columns()['nm_dokter'] ?? 'nm_dokter'], variant: 'success');

        return true;
    }

    public function render(): View
    {
        $db = DB::connection('khanza');
        $rows = $specialties = $employees = $prefixes = collect();
        $unavailable = false;
        try {
            if ($this->menu === 'dokter') {
                $prefixes = $db->table('maping_dokter_kode')->pluck('kode_prefix', 'kd_dokter');
                $specialties = $db->table('spesialis')->orderBy('nm_sps')->pluck('nm_sps', 'kd_sps');
            } else {
                $specialties = $db->table('jabatan')->orderBy('nm_jbtn')->pluck('nm_jbtn', 'kd_jbtn');
            }
            if ($this->employeePickerOpen) {
                $term = '%'.mb_substr(trim($this->employeeSearch), 0, 100).'%';
                $employees = $this->availableEmployees()->where(
                    fn (Builder $query) => $query->where('nik', 'like', $term)->orWhere('nama', 'like', $term)
                )->orderBy('nama')->orderBy('nik')->simplePaginate(20, ['nik', 'nama'], 'employeePage');
            }
            $fields = ['kd_dokter', 'nm_dokter', 'kd_sps', 'no_telp', 'status'];
            if ($this->menu === 'dokter') {
                $fields[] = 'no_ijn_praktek';
            }
            $rows = $db->table($this->menu)->orderBy($this->columns()['nm_dokter'] ?? 'nm_dokter')->get($this->selectedColumns($fields));
        } catch (QueryException) {
            $unavailable = true;
        }
        $search = mb_strtolower(trim($this->search));
        if ($search !== '') {
            $rows = $rows->filter(fn ($doctor) => str_contains(mb_strtolower(implode(' ', [
                $doctor->kd_dokter, $doctor->nm_dokter, $specialties[$doctor->kd_sps] ?? '', $prefixes[$doctor->kd_dokter] ?? '',
            ])), $search));
        }

        return $this->view(compact('rows', 'specialties', 'employees', 'prefixes', 'unavailable'));
    }
};
