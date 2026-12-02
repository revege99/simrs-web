<?php

use App\Actions\CpptCatalog;
use App\Actions\KhanzaMenu;
use App\Actions\SaveMedicineReceipt;
use Flux\Flux;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public ?array $pending = null;

    public function boot(KhanzaMenu $menus): void
    {
        abort_unless(isset($menus->visible(auth()->user())['penerimaan-obat']), 403);
    }

    public function render(CpptCatalog $catalog): View
    {
        $db = DB::connection('khanza');

        return $this->view([
            'today' => now('Asia/Jakarta')->toDateString(),
            'items' => $catalog->receiptItems(),
            'lookups' => [
                'Supplier' => $db->table('datasuplier')->orderBy('nama_suplier')->pluck('nama_suplier', 'kode_suplier'),
                'Petugas' => $db->table('petugas')->where('status', '1')->orderBy('nama')->pluck('nama', 'nip'),
                'Lokasi' => $db->table('bangsal')->where('status', '1')->orderBy('nm_bangsal')->pluck('nm_bangsal', 'kd_bangsal'),
            ],
        ]);
    }

    public function refreshMedicines(CpptCatalog $catalog): void
    {
        $catalog->refreshMedicineCatalogs();
        $this->dispatch('receipt-catalog-refreshed', items: $catalog->receiptItems());
        $this->skipRender();
    }

    public function confirmReceipt(array $header, array $items): void
    {
        $this->pending = null;
        $validator = Validator::make(['header' => $header, 'items' => $items], [
            'header' => 'required|array:invoice,arrival,date,order,due,supplier,officer,location,tax,stamp',
            'header.invoice' => 'required|string|max:20',
            'header.order' => 'required|string|max:20',
            'header.arrival' => 'required|date_format:Y-m-d',
            'header.date' => 'required|date_format:Y-m-d',
            'header.due' => 'required|date_format:Y-m-d|after_or_equal:header.date',
            'header.supplier' => 'required|string|max:5',
            'header.officer' => 'required|string|max:20',
            'header.location' => 'required|string|max:5',
            'header.tax' => 'required|numeric|min:0|max:100',
            'header.stamp' => 'required|numeric|min:0|max:100000000',
            'items' => 'required|array|list|max:100',
            'items.*' => 'required|array:code,unit,pack,quantity,price,discount,batch,expiry,updateMaster',
            'items.*.code' => 'required|string|max:15|distinct',
            'items.*.unit' => 'required|string|max:4',
            'items.*.pack' => 'required|numeric|gt:0|max:1000000',
            'items.*.quantity' => 'required|numeric|gt:0|max:1000000',
            'items.*.price' => 'required|numeric|min:0|max:100000000',
            'items.*.discount' => 'required|numeric|min:0|max:100',
            'items.*.batch' => 'nullable|string|max:20',
            'items.*.expiry' => 'nullable|date_format:Y-m-d|after_or_equal:1000-01-01',
            'items.*.updateMaster' => 'required|boolean',
        ], [], [
            'header.invoice' => 'nomor faktur', 'header.order' => 'SP/Order', 'header.arrival' => 'tanggal datang',
            'header.date' => 'tanggal faktur', 'header.due' => 'jatuh tempo', 'header.supplier' => 'supplier',
            'header.officer' => 'petugas', 'header.location' => 'lokasi', 'header.tax' => 'PPN', 'header.stamp' => 'meterai',
            'items' => 'daftar barang', 'items.*.quantity' => 'qty barang', 'items.*.price' => 'harga beli',
            'items.*.discount' => 'diskon', 'items.*.expiry' => 'tanggal kedaluwarsa', 'items.*.batch' => 'nomor batch',
        ]);
        if ($validator->fails()) {
            Flux::toast(heading: 'Periksa penerimaan', text: $validator->errors()->first(), variant: 'danger');

            return;
        }
        $this->resetValidation('receipt');
        $this->pending = $validator->validated();
        $this->modal('confirm-medicine-receipt')->show();
    }

    public function cancelReceipt(): void
    {
        $this->pending = null;
        $this->resetValidation('receipt');
    }

    public function saveReceipt(SaveMedicineReceipt $receipts, KhanzaMenu $menus, CpptCatalog $catalog): void
    {
        if ($this->pending === null) {
            return;
        }
        $this->resetValidation('receipt');
        $user = auth()->user();
        $actor = $user->khanza_staff_code ?? $user->khanza_doctor_code ?? 'Admin Khanza';
        $invoice = $this->pending['header']['invoice'];
        try {
            $receipts->handle($this->pending['header'], $this->pending['items'], $actor, isset($menus->visible($user)['obat-alkes-bhp']));
        } catch (ValidationException $exception) {
            $this->addError('receipt', $exception->validator->errors()->first());

            return;
        } catch (UniqueConstraintViolationException) {
            $this->addError('receipt', 'Faktur atau nomor jurnal sudah tercatat. Periksa nomor faktur sebelum mencoba lagi.');

            return;
        } catch (QueryException $exception) {
            report($exception);
            $this->addError('receipt', 'Penerimaan belum dapat disimpan. Periksa referensi barang dan akun jurnal Khanza.');

            return;
        }
        $this->cancelReceipt();
        $this->modal('confirm-medicine-receipt')->close();
        $catalog->refreshMedicineCatalogs();
        $this->dispatch('medicine-receipt-saved', items: $catalog->receiptItems());
        Flux::toast(heading: 'Penerimaan tersimpan', text: 'Faktur '.$invoice.' tercatat di Khanza.', variant: 'success');
    }
};
