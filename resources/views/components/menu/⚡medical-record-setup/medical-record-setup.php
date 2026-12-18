<?php

use App\Actions\KhanzaAccounts;
use App\Actions\KhanzaMenu;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public string $number = '';

    #[Locked]
    public ?string $originalNumber = null;

    #[Locked]
    public ?string $numberToDelete = null;

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless(isset(app(KhanzaMenu::class)->visible($user)['setup-rekam-medis']), 403);
        if (config('simrs.khanza_auth.enabled')) {
            abort_unless(app(KhanzaAccounts::class)->isActiveAdmin($user), 403);
        }
    }

    public function mount(): void
    {
        if ($this->numbers?->count() === 1) {
            $this->originalNumber = $this->number = $this->numbers->first();
        }
    }

    #[Computed]
    public function numbers(): ?Collection
    {
        try {
            return DB::connection('khanza')->table('set_no_rkm_medis')->orderBy('no_rkm_medis')->pluck('no_rkm_medis');
        } catch (QueryException) {
            return null;
        }
    }

    public function save(): void
    {
        $this->number = trim($this->number);
        $this->validate(['number' => ['required', 'max:15', 'regex:/^[0-9]+(?:[-.\/][0-9]+)*$/D']], attributes: ['number' => 'nomor acuan RM']);
        $db = DB::connection('khanza');
        try {
            $saved = $db->transaction(function () use ($db): bool {
                $table = $db->table('set_no_rkm_medis');
                $rows = (clone $table)->lockForUpdate()->pluck('no_rkm_medis');
                if ($rows->all() !== ($this->originalNumber === null ? [] : [$this->originalNumber])) {
                    return false;
                }

                if ($rows->isEmpty()) {
                    $table->insert(['no_rkm_medis' => $this->number]);
                } else {
                    $table->where('no_rkm_medis', $this->originalNumber)->update(['no_rkm_medis' => $this->number]);
                }

                return true;
            }, attempts: 3);
        } catch (QueryException) {
            $saved = false;
        }

        if (! $saved) {
            $this->reloadNumber();
            Flux::toast(text: 'Nomor acuan belum tersimpan. Periksa kembali data Khanza.', variant: 'danger');

            return;
        }

        $this->originalNumber = $this->number;
        unset($this->numbers);
        Flux::toast(text: 'Nomor acuan rekam medis tersimpan.', variant: 'success');
    }

    public function confirmDeletion(string $number): void
    {
        abort_unless($this->numbers?->containsStrict($number), 404);
        $this->numberToDelete = $number;
        $this->modal('delete-medical-record-counter')->show();
    }

    public function cancelDeletion(): void
    {
        $this->numberToDelete = null;
    }

    public function delete(): void
    {
        abort_if($this->numberToDelete === null, 422);
        try {
            $deleted = DB::connection('khanza')->table('set_no_rkm_medis')
                ->where('no_rkm_medis', $this->numberToDelete)->delete();
        } catch (QueryException) {
            $deleted = 0;
        }

        $this->modal('delete-medical-record-counter')->close();
        $this->cancelDeletion();
        $this->reloadNumber();
        Flux::toast(text: $deleted > 0 ? 'Nomor acuan rekam medis dihapus.' : 'Nomor acuan sudah berubah atau belum dapat dihapus.',
            variant: $deleted > 0 ? 'success' : 'danger');
    }

    private function reloadNumber(): void
    {
        unset($this->numbers);
        $this->originalNumber = $this->numbers?->count() === 1 ? $this->numbers->first() : null;
        $this->number = $this->originalNumber ?? '';
    }
};
