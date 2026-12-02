<?php

use App\Actions\KhanzaAccounts;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public bool $admin = false;

    #[Locked]
    public ?string $selected = null;

    #[Locked]
    public ?array $pending = null;

    public string $identifier = '';

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless($user?->hasVerifiedEmail() && $user->khanza_admin, 403);
        if (config('simrs.khanza_auth.enabled')) {
            abort_unless(app(KhanzaAccounts::class)->isActiveAdmin($user), 403);
        }
    }

    public function mount(bool $admin = false): void
    {
        $this->admin = $admin;
    }

    #[Computed]
    public function accounts(): array
    {
        return app(KhanzaAccounts::class)->rows($this->admin);
    }

    #[Computed]
    public function accountName(): ?string
    {
        return $this->admin || trim($this->identifier) === '' ? null : app(KhanzaAccounts::class)->name(trim($this->identifier));
    }

    #[Computed]
    public function permissions(): array
    {
        return $this->admin || $this->selected === null ? [] : app(KhanzaAccounts::class)->permissions($this->selected);
    }

    public function selectAccount(string $id, KhanzaAccounts $accounts): void
    {
        abort_unless(collect($this->accounts)->contains(fn (object $account): bool => $account->account_id === $id), 404);
        if (! $this->admin && $this->selected === $id) {
            $this->clearAccount();

            return;
        }

        $this->reset('pending');
        $this->selected = $this->identifier = $id;
        $this->dispatch('account-password-fill', password: $accounts->password($this->admin, $id) ?? '');
    }

    public function clearAccount(): void
    {
        $this->reset('selected', 'identifier', 'pending');
        $this->dispatch('account-password-clear');
    }

    public function confirmAccount(string $operation): void
    {
        abort_unless($this->selected !== null && in_array($operation, ['update', 'delete'], true), 403);
        $this->pending = ['operation' => $operation, 'identifier' => trim($this->identifier)];
        $this->modal('confirm-khanza-account')->show();
    }

    public function cancelConfirmation(): void
    {
        $this->reset('pending');
    }

    public function saveAccount(string $password): void
    {
        abort_unless($this->selected === null, 403);
        $this->writeAccount('create', trim($this->identifier), $password);
    }

    public function applyAccount(string $password): void
    {
        abort_if($this->pending === null || $this->selected === null, 403);
        $this->writeAccount($this->pending['operation'], $this->pending['identifier'], $password);
    }

    private function writeAccount(string $operation, string $identifier, string $password): void
    {
        $user = auth()->user();
        $renamingCurrentAdmin = $this->admin && $operation === 'update' && $identifier !== $this->selected
            && $user->khanza_identity === hash('sha256', "admin\0".$this->selected);

        try {
            if ($operation !== 'delete') {
                Validator::make(['identifier' => $identifier, 'password' => $password], [
                    'identifier' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1f\x7f]/'],
                    'password' => [$operation === 'create' ? 'required' : 'nullable', 'string', 'max:255'],
                ], [
                    'identifier.required' => 'Isi ID akun.',
                    'identifier.max' => 'ID akun maksimal 100 karakter.',
                    'identifier.not_regex' => 'ID akun mengandung karakter yang tidak valid.',
                    'password.required' => 'Isi password akun.',
                    'password.max' => 'Password maksimal 255 karakter.',
                ])->validate();
            }
            app(KhanzaAccounts::class)->write($this->admin, $identifier, $this->selected, $password, $operation, $user);
        } catch (ValidationException $error) {
            Flux::toast(heading: 'Periksa data akun', text: $error->validator->errors()->first(), variant: 'danger');

            return;
        } catch (QueryException) {
            Flux::toast(heading: 'Akun gagal diproses', text: 'Periksa kembali data atau coba lagi.', variant: 'danger');

            return;
        }

        if ($renamingCurrentAdmin) {
            Auth::guard('web')->logout();
            $session = session();
            $session->invalidate();
            $session->regenerateToken();
            $session->flash('status', 'ID admin berhasil diubah. Masuk dengan ID baru.');
            $this->skipRender();
            $this->redirectRoute('login');

            return;
        }

        $this->modal('confirm-khanza-account')->close();
        $this->clearAccount();
        unset($this->accounts);
        $message = match ($operation) {
            'create' => 'Akun disimpan',
            'update' => 'Akun diubah',
            'delete' => 'Akun dihapus',
        };
        Flux::toast(text: 'Perubahan tercatat di Khanza.', heading: $message, variant: $operation === 'delete' ? 'danger' : 'success');
    }
};
