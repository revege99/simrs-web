<section class="visit-list-panel"
    x-data x-on:satusehat-secret-clear="$refs.clientSecret.value = ''">
    <div class="visit-list-toolbar">
        <h1 class="text-section-title font-semibold text-workspace-heading dark:text-zinc-100">Konfigurasi SATUSEHAT</h1>
    </div>

    @if ($available)
        <form class="compact-form grid gap-4 p-4" x-on:submit.prevent="$wire.save($refs.clientSecret.value)">
            <fieldset class="grid gap-3 lg:grid-cols-2">
                <legend class="mb-2 text-section-title font-semibold">Endpoint</legend>
                <flux:input label="Auth URL" wire:model="authUrl" type="url" placeholder="https://…/oauth2/v1/accesstoken" />
                <flux:input label="FHIR URL" wire:model="fhirUrl" type="url" placeholder="https://…/fhir-r4/v1" />
            </fieldset>
            <fieldset class="grid gap-3 border-t border-workspace-line pt-3 lg:grid-cols-2 dark:border-zinc-700">
                <legend class="text-section-title font-semibold">Kredensial</legend>
                <flux:input label="Client ID" wire:model="clientId" maxlength="255" />
                <div>
                    <flux:input label="Client Secret" type="password" x-ref="clientSecret" autocomplete="new-password" maxlength="255"
                        :placeholder="$hasCredentials ? 'Kosongkan untuk mempertahankan secret' : null" />
                    <flux:error name="secret" />
                </div>
                <flux:input label="Organization ID" wire:model="organizationId" maxlength="50" />
                <flux:input label="Location ID" wire:model="locationId" maxlength="50" />
            </fieldset>
            <div class="flex justify-end border-t border-workspace-line pt-3 dark:border-zinc-700">
                <flux:button type="submit" size="sm" variant="primary" icon="check" wire:loading.attr="disabled" class="enabled:cursor-pointer">Simpan</flux:button>
            </div>
        </form>
    @else
        <p class="p-4 text-xs">Tabel SATUSEHAT belum siap. Jalankan <code>php artisan service:satu-sehat --install</code> pada server SIMRS.</p>
    @endif
</section>