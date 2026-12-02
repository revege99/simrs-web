<?php

use Flux\Flux;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    private const URL_FIELDS = ['pcare_url', 'antrol_url'];

    private const CREDENTIAL_FIELDS = [
        'consumer_id', 'application_code', 'secret_key', 'antrol_user_key', 'pcare_user_key', 'username', 'password',
    ];

    #[Locked]
    public string $menu;

    public array $settings = [];

    #[Locked]
    public bool $credentialsVisible = false;

    #[Locked]
    public bool $editingCredentials = false;

    #[Locked]
    public array $credentialVersions = [];

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless($user?->hasVerifiedEmail() && $user->khanza_admin, 403);
    }

    public function mount(string $menu): void
    {
        abort_unless(in_array($menu, ['base-url-bridging', 'kredensial-bridging'], true), 404);
        $this->menu = $menu;

        if ($menu === 'base-url-bridging') {
            $this->settings = DB::table('bridging_settings')->whereIn('name', self::URL_FIELDS)
                ->pluck('encrypted_value', 'name')->map(fn (string $value): string => Crypt::decryptString($value))->all();
        }
    }

    #[Computed]
    public function configuredFields(): array
    {
        return DB::table('bridging_settings')->whereIn('name', $this->fields())->pluck('updated_at', 'name')->all();
    }

    public function selectCredentials(): void
    {
        abort_unless($this->menu === 'kredensial-bridging', 404);
        if (! $this->editingCredentials) {
            $this->loadCredentials();
        }
        $this->dispatch('bridging-credentials-selected');
    }

    public function editCredentials(): void
    {
        abort_unless($this->credentialsVisible, 403);
        $this->editingCredentials = true;
    }

    public function cancelCredentialEdit(): void
    {
        abort_unless($this->editingCredentials, 403);
        $this->resetValidation();
        $this->loadCredentials();
    }

    public function closeCredentials(): void
    {
        abort_unless($this->menu === 'kredensial-bridging', 404);
        $this->resetValidation();
        $this->reset(['settings', 'credentialsVisible', 'editingCredentials', 'credentialVersions']);
    }

    private function loadCredentials(): void
    {
        $stored = DB::table('bridging_settings')->whereIn('name', self::CREDENTIAL_FIELDS)->orderBy('name')
            ->pluck('encrypted_value', 'name')->all();
        $this->settings = array_map(Crypt::decryptString(...), $stored);
        $this->credentialVersions = $this->versions($stored);
        $this->credentialsVisible = true;
        $this->editingCredentials = false;
    }

    private function versions(array $stored): array
    {
        return array_map(fn (string $value): string => hash('sha256', $value), $stored);
    }

    public function save(): void
    {
        $credentials = $this->menu === 'kredensial-bridging';
        abort_if($credentials && ! $this->editingCredentials, 403);
        $fields = $this->fields();
        $rules = ['settings' => ['array:'.implode(',', $fields)]];
        foreach ($fields as $field) {
            $rules['settings.'.$field] = in_array($field, self::URL_FIELDS, true)
                ? ['nullable', 'string', 'max:500', 'url:http,https']
                : ['nullable', 'string', 'max:500'];
            if (in_array($field, ['consumer_id', 'application_code'], true)) {
                $rules['settings.'.$field][] = 'regex:/\A[0-9]+\z/';
            }
        }

        $values = $this->validate($rules, [
            'settings.consumer_id.regex' => 'Consumer ID harus berupa angka asli dari BPJS.',
            'settings.application_code.regex' => 'Kode Aplikasi harus berupa angka asli dari BPJS.',
        ])['settings'];
        $changed = [];
        foreach ($values as $field => $value) {
            if ($field !== 'password' && is_string($value)) {
                $value = trim($value);
            }
            if ($value === null || $value === '') {
                continue;
            }
            if (in_array($field, self::URL_FIELDS, true)) {
                $parts = parse_url($value);
                if (str_contains($value, '\\') || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
                    $this->addError('settings.'.$field, 'Masukkan base URL tanpa kredensial, query, atau fragmen.');

                    return;
                }
                $value = rtrim($value, '/');
            }

            $changed[] = ['name' => $field, 'encrypted_value' => Crypt::encryptString($value), 'updated_at' => now()];
        }

        if ($changed === []) {
            $this->addError('settings', 'Isi setidaknya satu kolom yang ingin disimpan.');

            return;
        }

        $saved = DB::transaction(function () use ($credentials, $changed): bool {
            if ($credentials) {
                $current = DB::table('bridging_settings')->whereIn('name', self::CREDENTIAL_FIELDS)->orderBy('name')
                    ->lockForUpdate()->pluck('encrypted_value', 'name')->all();
                if ($this->versions($current) !== $this->credentialVersions) {
                    return false;
                }
                $changed = array_values(array_filter($changed, fn (array $entry): bool => ! isset($current[$entry['name']])
                    || Crypt::decryptString($current[$entry['name']]) !== Crypt::decryptString($entry['encrypted_value'])));
            }

            if ($changed !== []) {
                DB::table('bridging_settings')->upsert($changed, ['name'], ['encrypted_value', 'updated_at']);
            }

            return true;
        }, attempts: 3);
        if (! $saved) {
            $this->addError('settings', 'Konfigurasi sudah berubah di sesi lain. Klik Batal untuk memuat ulang nilainya.');

            return;
        }
        unset($this->configuredFields);
        if ($credentials) {
            $this->loadCredentials();
        }
        Flux::toast(text: 'Konfigurasi berhasil diperbarui.', heading: 'Pengaturan bridging tersimpan', variant: 'success');
    }

    private function fields(): array
    {
        return $this->menu === 'base-url-bridging' ? self::URL_FIELDS : self::CREDENTIAL_FIELDS;
    }
};
