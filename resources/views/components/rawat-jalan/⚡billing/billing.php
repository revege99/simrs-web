<?php

use App\Actions\ReadOutpatientBilling;
use App\Actions\WriteOutpatientPayment;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    private const TABS = ['tagihan' => 'Data Tagihan', 'pembayaran' => 'Pembayaran', 'permintaan' => 'Status Permintaan'];

    #[Locked]
    public string $visitNumber;

    #[Locked]
    public string $tab;

    public function boot(): void
    {
        Gate::authorize('view-khanza-outpatient-billing');
    }

    public function mount(string $visitNumber, string $tab): void
    {
        abort_unless(array_key_exists($tab, self::TABS) && preg_match('/\A[0-9]{4}\/[0-9]{2}\/[0-9]{2}\/[0-9]{6}\z/', $visitNumber), 404);
        $this->visitNumber = $visitNumber;
        $this->tab = $tab;
    }

    #[Computed]
    public function tabs(): array
    {
        return self::TABS;
    }

    #[Computed]
    public function visit(): object
    {
        $user = auth()->user();
        $visit = app(ReadOutpatientBilling::class)->visit($this->visitNumber, $user->khanza_admin ? null : $user->khanza_doctor_code);
        abort_if($visit === null, 404);

        return $visit;
    }

    #[Computed]
    public function receipt(): ?object
    {
        try {
            return app(ReadOutpatientBilling::class)->receipt($this->visit->no_rawat);
        } catch (QueryException) {
            return null;
        }
    }

    #[Computed]
    public function details(): mixed
    {
        $visit = $this->visit;
        $billing = app(ReadOutpatientBilling::class);

        try {
            return match ($this->tab) {
                'tagihan' => $billing->charges($visit),
                'pembayaran' => $billing->payments($visit, $this->receipt),
                'permintaan' => $billing->requests($visit->no_rawat),
            };
        } catch (QueryException) {
            return null;
        }
    }

    public function savePayment(array $input, WriteOutpatientPayment $writer): void
    {
        abort_unless($this->tab === 'pembayaran', 403);
        try {
            $data = Validator::make($input, [
                'version' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
                'categories' => ['required', 'array', 'list', 'max:9'],
                'categories.*' => ['string', 'distinct:strict'],
                'payments' => ['present', 'array', 'list', 'max:100'],
                'payments.*' => ['array:name,amount'],
                'payments.*.name' => ['required', 'string', 'max:50', 'distinct:strict'],
                'payments.*.amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000000'],
                'receivables' => ['present', 'array', 'list', 'max:100'],
                'receivables.*' => ['array:name,amount,due'],
                'receivables.*.name' => ['required', 'string', 'max:50', 'distinct:strict'],
                'receivables.*.amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:1000000000'],
                'receivables.*.due' => ['required', 'date_format:Y-m-d'],
            ], [
                'categories.required' => 'Centang semua komponen tagihan sebelum menyimpan.',
                '*.amount.decimal' => 'Nominal maksimal dua angka desimal.',
                'receivables.*.due.required' => 'Isi tanggal jatuh tempo piutang.',
            ])->validate();
            $details = $this->details;
            if ($details === null || $details['posted']) {
                throw ValidationException::withMessages(['payment' => 'Kunjungan tidak dapat dibayar atau pembayaran sudah tercatat.']);
            }
            if (array_diff(array_keys($details['categoryAmounts']), $data['categories']) !== []) {
                throw ValidationException::withMessages(['payment' => 'Centang semua komponen tagihan sebelum menyimpan.']);
            }
            $note = $writer->handle(
                auth()->user(), $this->visitNumber, $data['version'],
                $this->normalizeAmounts($data['payments']), $this->normalizeAmounts($data['receivables']),
            );
        } catch (ValidationException $exception) {
            Flux::toast(heading: 'Pembayaran belum tersimpan', text: $exception->validator->errors()->first(), variant: 'danger');

            return;
        } catch (QueryException) {
            Flux::toast(heading: 'Pembayaran gagal disimpan', text: 'Transaksi dibatalkan. Periksa data Khanza atau muat ulang halaman.', variant: 'danger');

            return;
        }

        unset($this->visit, $this->receipt, $this->details);
        Flux::toast(heading: 'Pembayaran tersimpan', text: 'No. Nota '.$note, variant: 'success');
    }

    private function normalizeAmounts(array $rows): array
    {
        return array_map(function (array $row): array {
            $row['amount'] = (int) round((float) $row['amount'] * 100);

            return $row;
        }, $rows);
    }

    public function rupiah(float|int|string|null $amount): string
    {
        return 'Rp '.number_format((float) $amount, 2, ',', '.');
    }
};
