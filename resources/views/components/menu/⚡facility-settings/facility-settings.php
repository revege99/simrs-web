<?php

use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    private const FIELDS = [
        'nama_instansi' => ['Nama Instansi', 60],
        'alamat_instansi' => ['Alamat', 150],
        'kabupaten' => ['Kabupaten/Kota', 30],
        'propinsi' => ['Provinsi', 30],
        'kontak' => ['Kontak', 50],
        'email' => ['Email', 50],
        'nama_yayasan' => ['Nama Yayasan', 100],
    ];

    #[Locked]
    public ?string $selectedName = null;

    public array $form = [];

    public $logo = null;

    public $wallpaper = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->khanza_admin && auth()->user()->hasVerifiedEmail(), 403);
    }

    public function selectSetting(string $name): void
    {
        $row = DB::connection('khanza')->table('setting')->where('nama_instansi', $name)->first(array_keys(self::FIELDS));
        abort_if($row === null, 404);

        $this->selectedName = $row->nama_instansi;
        $this->form = (array) $row;
        $this->reset('logo', 'wallpaper');
        $this->resetValidation();
        $this->dispatch('facility-setting-selected');
    }

    public function save(): void
    {
        abort_if($this->selectedName === null, 422);

        $rules = [
            'form' => ['required', 'array:'.implode(',', array_keys(self::FIELDS))],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=3000,max_height=3000'],
            'wallpaper' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:max_width=4096,max_height=4096'],
        ];
        foreach (self::FIELDS as $field => [, $length]) {
            $rules['form.'.$field] = [$field === 'nama_instansi' ? 'required' : 'nullable', 'string', 'max:'.$length];
        }
        $validated = $this->validate($rules);
        $values = $validated['form'];
        foreach (['logo', 'wallpaper'] as $image) {
            if ($this->{$image} !== null) {
                $values[$image] = $this->{$image}->get();
            }
        }

        $connection = DB::connection('khanza');
        try {
            $connection->transaction(function () use ($connection, $values): void {
                $record = $connection->table('setting')->where('nama_instansi', $this->selectedName);
                abort_if((clone $record)->lockForUpdate()->first(['nama_instansi']) === null, 404);
                $record->update($values);
            });
        } catch (QueryException) {
            $this->addError('form.nama_instansi', 'Pengaturan gagal disimpan. Periksa apakah nama instansi sudah digunakan.');

            return;
        }

        $this->selectSetting($values['nama_instansi']);
        Flux::toast(heading: 'Pengaturan tersimpan', text: 'Data instansi berhasil diperbarui.', variant: 'success');
    }

    public function render(): View
    {
        $settings = DB::connection('khanza')->table('setting')->orderBy('nama_instansi')
            ->select('nama_instansi', 'kabupaten', 'propinsi', 'kontak', 'email')
            ->selectRaw('CASE WHEN LENGTH(logo) > 0 THEN 1 ELSE 0 END AS has_logo, CASE WHEN LENGTH(wallpaper) > 0 THEN 1 ELSE 0 END AS has_wallpaper')->get();
        $preview = null;
        if ($this->selectedName !== null) {
            $bytes = DB::connection('khanza')->table('setting')->where('nama_instansi', $this->selectedName)->value('logo');
            $type = is_string($bytes) && $bytes !== '' ? (getimagesizefromstring($bytes)['mime'] ?? null) : null;
            if (in_array($type, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
                $preview = 'data:'.$type.';base64,'.base64_encode($bytes);
            }
        }

        return $this->view(['settings' => $settings, 'fields' => self::FIELDS, 'preview' => $preview]);
    }
};
