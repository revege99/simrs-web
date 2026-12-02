<section class="visit-list-panel" x-data x-on:account-password-clear="$refs.accountPassword.value = ''"
    x-on:account-password-fill="$refs.accountPassword.value = $event.detail.password">
    <div class="visit-list-toolbar">
        <h1 class="text-section-title font-semibold text-workspace-heading dark:text-zinc-100">{{ $admin ? 'Set Admin' : 'User' }}</h1>
        @if ($admin && $selected !== null)
            <flux:button type="button" size="sm" icon="plus" wire:click="clearAccount" class="enabled:cursor-pointer">Baru</flux:button>
        @endif
    </div>

    <div class="compact-form flex shrink-0 flex-wrap items-center gap-x-4 gap-y-2 border-b border-workspace-line p-3 text-compact-table dark:border-zinc-700">
        <div class="flex items-center gap-2">
            <label for="account-identifier" class="font-medium">{{ $admin ? 'ID Admin' : 'ID Dokter/Petugas' }}</label>
            <flux:input id="account-identifier" wire:model.live.debounce.350ms="identifier" maxlength="100" autocomplete="off" class="w-40!" />
        </div>
        @unless ($admin)
            <div class="flex items-center gap-2">
                <label for="account-name" class="font-medium">Nama</label>
                <flux:input id="account-name" :value="$this->accountName ?? ''" :key="$identifier" readonly class="w-64! max-w-full" />
            </div>
        @endunless
        <div class="flex items-center gap-2" wire:ignore>
            <label for="account-password" class="font-medium">Password</label>
            <input id="account-password" type="text" x-ref="accountPassword" spellcheck="false" autocapitalize="off" maxlength="255" autocomplete="new-password"
                class="h-[30px] w-44 rounded-md border border-workspace-line bg-white px-2 text-xs dark:border-zinc-700 dark:bg-zinc-900" />
        </div>
        @if ($selected !== null)
            <p class="text-slate-600 dark:text-zinc-300">Kosongkan password untuk mempertahankannya.</p>
        @endif
    </div>

    <div class="min-h-0 flex-1 overflow-auto overscroll-contain">
        @if ($this->permissions !== [])
            <details class="m-3 rounded-md border border-workspace-line px-3 py-2 text-compact-table dark:border-zinc-700" wire:key="account-permissions-{{ sha1($selected) }}">
                <summary class="cursor-pointer font-semibold">Hak akses {{ $selected }}</summary>
                <dl class="mt-2 grid gap-x-5 gap-y-1 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($this->permissions as $permission => $value)
                        <div class="flex justify-between gap-2 border-b border-workspace-line py-1 dark:border-zinc-700">
                            <dt class="break-all">{{ $permission }}</dt>
                            <dd class="shrink-0 font-medium">{{ $value === 'true' ? 'Aktif' : 'Nonaktif' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </details>
        @endif

        <flux:table class="compact-table striped-table" :aria-label="$admin ? 'Daftar admin' : 'Daftar user'">
            <flux:table.columns sticky>
                <flux:table.column>{{ $admin ? 'ID Admin' : 'ID Dokter/Petugas' }}</flux:table.column>
                @unless ($admin)
                    <flux:table.column>Nama</flux:table.column>
                @endunless
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->accounts as $index => $account)
                    <flux:table.row wire:key="account-{{ $index }}-{{ sha1($account->account_id) }}"
                        wire:click="selectAccount(@js($account->account_id))" @class(['cursor-pointer hover:bg-teal-50 dark:hover:bg-zinc-800', '!bg-teal-100 dark:!bg-teal-950' => $selected === $account->account_id])>
                        <flux:table.cell>
                            <button type="button" class="cursor-pointer text-start font-semibold"
                                aria-pressed="{{ $selected === $account->account_id ? 'true' : 'false' }}" wire:click.stop="selectAccount(@js($account->account_id))">{{ $account->account_id }}</button>
                        </flux:table.cell>
                        @unless ($admin)
                            <flux:table.cell>{{ $account->name ?? '—' }}</flux:table.cell>
                        @endunless
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell :colspan="$admin ? 1 : 2">Belum ada akun.</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

    </div>

    <footer aria-label="Tindakan akun" class="flex shrink-0 justify-end gap-2 border-t border-workspace-line px-3 py-2.5 dark:border-zinc-700 [&_button:enabled]:cursor-pointer">
        <flux:button type="button" size="sm" variant="danger" icon="trash" :disabled="$selected === null" wire:click="confirmAccount('delete')">Hapus</flux:button>
        <flux:button type="button" size="sm" icon="pencil-square" :disabled="$selected === null" wire:click="confirmAccount('update')">Ubah</flux:button>
        <flux:button type="button" size="sm" variant="primary" icon="check" :disabled="$selected !== null"
            x-on:click="$wire.saveAccount($refs.accountPassword.value)" wire:loading.attr="disabled">Simpan</flux:button>
    </footer>

    <flux:modal name="confirm-khanza-account" wire:close="cancelConfirmation" class="w-full max-w-md!" aria-labelledby="confirm-account-title">
        @if ($pending !== null)
            @php($deleting = $pending['operation'] === 'delete')
            <x-action-confirmation heading-id="confirm-account-title" :heading="$deleting ? 'Hapus akun' : 'Ubah akun'"
                :danger="$deleting" :confirm-label="$deleting ? 'Ya, hapus' : 'Ya, ubah'"
                :confirm-expression="$deleting ? '$wire.applyAccount(\'\')' : '$wire.applyAccount($refs.accountPassword.value)'">
                {{ $deleting ? 'Hapus akun' : 'Simpan perubahan untuk akun' }} <strong>{{ $selected }}</strong>?
            </x-action-confirmation>
        @endif
    </flux:modal>
</section>
