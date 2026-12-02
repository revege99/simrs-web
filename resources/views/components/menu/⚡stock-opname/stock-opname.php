<?php

use App\Actions\KhanzaMenu;
use App\Actions\StockOpname;
use Flux\Flux;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    public string $date = '';

    public string $location = '';

    public string $note = '';

    #[Locked]
    public ?array $pending = null;

    public function boot(): void
    {
        abort_unless(isset(app(KhanzaMenu::class)->visible(auth()->user())['stok-opname']), 403);
    }

    public function mount(): void
    {
        $this->date = now('Asia/Jakarta')->toDateString();
    }

    #[Computed]
    public function locations(): array
    {
        return app(StockOpname::class)->locations();
    }

    public function refreshCatalog(StockOpname $opname): void
    {
        $opname->refreshCatalog();
        $this->dispatch('stock-opname-refresh');
    }

    public function confirmSave(array $counts): void
    {
        $this->resetValidation();
        $this->pending = null;
        $header = validator([
            'date' => $this->date, 'location' => $this->location, 'note' => $this->note,
        ], [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'location' => ['required', 'string', 'max:5'],
            'note' => ['required', 'string', 'max:60', 'regex:/\S/'],
        ], [
            'date.required' => 'Isi tanggal opname.',
            'date.date_format' => 'Tanggal opname tidak valid.',
            'date.before_or_equal' => 'Tanggal opname tidak boleh melebihi hari ini.',
            'location.required' => 'Pilih lokasi opname.',
            'location.max' => 'Kode lokasi tidak valid.',
            'note.required' => 'Isi keterangan opname.',
            'note.regex' => 'Isi keterangan opname.',
            'note.max' => 'Keterangan maksimal 60 karakter.',
        ]);
        if ($header->fails()) {
            $this->notifyError($header->errors()->first());

            return;
        }
        $validatedCounts = validator(['counts' => $counts], [
            'counts' => ['required', 'array', 'list', 'max:5000'],
            'counts.*' => ['required', 'array:code,qty,stock,price'],
            'counts.*.code' => ['required', 'string', 'max:15', 'distinct:ignore_case'],
            'counts.*.qty' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'counts.*.stock' => ['required', 'numeric', 'between:-1000000000,1000000000'],
            'counts.*.price' => ['required', 'numeric', 'min:0'],
        ]);
        if ($validatedCounts->fails()) {
            $this->notifyError('Isi Qty Real dengan angka nol atau lebih pada setidaknya satu barang.');

            return;
        }

        $this->pending = $header->validated() + $validatedCounts->validated();
        $this->modal('confirm-stock-opname')->show();
    }

    public function saveOpname(StockOpname $opname): void
    {
        abort_if($this->pending === null, 403);
        $this->resetValidation('opname');
        $operator = auth()->user()->khanza_staff_code ?? auth()->user()->khanza_doctor_code ?? 'Admin Khanza';
        try {
            $count = $opname->save($this->pending['date'], $this->pending['location'], trim($this->pending['note']), $this->pending['counts'], $operator);
        } catch (ValidationException $error) {
            $this->notifyError($error->validator->errors()->first());

            return;
        } catch (UniqueConstraintViolationException) {
            $this->notifyError('Ada barang yang sudah diopname pada tanggal dan lokasi ini. Tidak ada perubahan yang disimpan.');

            return;
        }
        $this->reset('pending');
        $this->modal('confirm-stock-opname')->close();
        $this->dispatch('stock-opname-saved');
        Flux::toast(text: 'Stok '.$count.' barang diperbarui.', heading: 'Stok opname tersimpan', variant: 'success');
    }

    private function notifyError(string $message): void
    {
        $this->addError('opname', $message);
        Flux::toast(heading: 'Periksa stok opname', text: $message, variant: 'danger');
    }

    public function cancelSave(): void
    {
        $this->reset('pending');
        $this->resetValidation('opname');
    }
};
