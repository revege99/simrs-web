<?php

use App\Actions\KhanzaAccounts;
use App\Actions\KhanzaMenu;
use App\Actions\SatuSehatSettings;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public string $clientId = '';

    public string $organizationId = '';

    public string $locationId = '';

    public string $authUrl = '';

    public string $fhirUrl = '';

    #[Locked]
    public bool $available = false;

    #[Locked]
    public bool $hasCredentials = false;

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless(isset(app(KhanzaMenu::class)->visible($user)['konfigurasi-satusehat']), 403);
        if (config('simrs.khanza_auth.enabled')) {
            abort_unless(app(KhanzaAccounts::class)->isActiveAdmin($user), 403);
        }
    }

    public function mount(SatuSehatSettings $settings): void
    {
        try {
            $this->available = $settings->missingTables() === [];
            if (! $this->available) {
                return;
            }

            $credentials = $settings->credentials(includeSecret: false);
            $urls = $settings->urls();
            $this->hasCredentials = $credentials !== null;
            $this->clientId = $credentials->client_id ?? '';
            $this->organizationId = $credentials->organization_id ?? '';
            $this->locationId = $credentials->location_id ?? '';
            $this->authUrl = $urls->auth_url ?? '';
            $this->fhirUrl = $urls->fhir_url ?? '';
        } catch (QueryException) {
            $this->available = false;
        }
    }

    public function save(string $secret, SatuSehatSettings $settings): void
    {
        abort_unless($this->available, 409);
        $values = $this->validate([
            'clientId' => ['required', 'max:255'],
            'organizationId' => ['required', 'max:50'],
            'locationId' => ['required', 'max:50'],
            'authUrl' => ['required', 'url:https', 'max:255'],
            'fhirUrl' => ['required', 'url:https', 'max:255'],
        ], attributes: [
            'clientId' => 'Client ID', 'organizationId' => 'Organization ID', 'locationId' => 'Location ID',
            'authUrl' => 'Auth URL', 'fhirUrl' => 'FHIR URL',
        ]);
        if (! SatuSehatSettings::validEndpointPair($values['authUrl'], $values['fhirUrl'])) {
            $this->addError('authUrl', 'Gunakan Auth URL dan FHIR URL resmi dari lingkungan SATUSEHAT yang sama.');

            return;
        }

        $secretValidation = validator(['secret' => $secret], [
            'secret' => [$this->hasCredentials ? 'nullable' : 'required', 'string', 'max:255'],
        ], attributes: ['secret' => 'Client Secret']);
        if ($secretValidation->fails()) {
            $this->addError('secret', $secretValidation->errors()->first());

            return;
        }

        $credentials = Arr::mapWithKeys(Arr::only($values, ['clientId', 'organizationId', 'locationId']),
            fn (string $value, string $key): array => [str($key)->snake()->toString() => $value]);
        if ($secret !== '') {
            $credentials['client_secret'] = $secret;
        }

        try {
            $settings->save($credentials, ['auth_url' => $values['authUrl'], 'fhir_url' => $values['fhirUrl']]);
        } catch (QueryException) {
            Flux::toast(heading: 'Konfigurasi gagal disimpan', text: 'Periksa koneksi dan tabel SATUSEHAT di Khanza.', variant: 'danger');

            return;
        }

        $this->hasCredentials = true;
        $this->dispatch('satusehat-secret-clear');
        Flux::toast(heading: 'Konfigurasi SATUSEHAT tersimpan', text: 'Worker akan membaca konfigurasi ini saat dimulai kembali.', variant: 'success');
    }
};
