<?php

namespace App\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CpptCatalog
{
    private function medicineCacheKey(string $catalog): string
    {
        $db = DB::connection('khanza');
        $source = hash('sha256', $db->getConfig('host').'|'.$db->getDatabaseName());
        $version = in_array($catalog, ['medicine-master', 'receipt-items'], true) ? 'v2' : 'v1';

        return 'cppt-catalog:'.$version.':'.$source.':'.$catalog;
    }

    public function refreshMedicineCatalogs(): void
    {
        foreach (['medicine-master', 'receipt-items', 'medicines'] as $catalog) {
            Cache::forget($this->medicineCacheKey($catalog));
        }
    }

    public function receiptItems(): array
    {
        $db = DB::connection('khanza');

        return Cache::remember($this->medicineCacheKey('receipt-items'), now()->addHours(12), fn (): array => $db->table('databarang as item')
            ->leftJoin('kodesatuan as retail', 'retail.kode_sat', '=', 'item.kode_sat')
            ->leftJoin('kodesatuan as purchase', 'purchase.kode_sat', '=', 'item.kode_satbesar')
            ->where('item.status', '1')->orderBy('item.nama_brng')->orderBy('item.kode_brng')
            ->get(['item.kode_brng as code', 'item.nama_brng as name', 'retail.satuan as unit', 'purchase.satuan as purchaseUnit',
                'item.kode_satbesar as buyCode', 'item.kode_sat as retailCode', 'item.h_beli as price', 'item.isi as pack', 'item.expire as expiry'])
            ->map(function (object $item): array {
                $item->pack = $item->buyCode === $item->retailCode ? 1 : (float) $item->pack;
                $item->price = $item->price === null ? null : round((float) $item->price * $item->pack, 2);
                $item->expiry = $item->expiry === '0000-00-00' ? null : $item->expiry;

                return (array) $item;
            })->all());
    }

    public function medicineMaster(): array
    {
        $db = DB::connection('khanza');

        return Cache::remember($this->medicineCacheKey('medicine-master'), now()->addHours(12), fn (): array => $db->table('databarang')
            ->orderBy('kode_brng')->get(['kode_brng', 'nama_brng', 'kode_sat', 'kdjns', 'stokminimal', 'status'])
            ->map(fn (object $medicine): array => (array) $medicine)->all());
    }

    /** @return list<array{code: string, name: string, unit?: string}> */
    public function items(string $type): array
    {
        $khanza = DB::connection('khanza');
        $source = hash('sha256', $khanza->getConfig('host').'|'.$khanza->getDatabaseName());

        return Cache::remember('cppt-catalog:v1:'.$source.':'.$type, now()->addHours(12), function () use ($khanza, $type): array {
            return match ($type) {
                'diagnoses' => $khanza->table('penyakit')->orderBy('kd_penyakit')
                    ->get(['kd_penyakit as code', 'nm_penyakit as name'])
                    ->map(fn (object $item) => ['code' => (string) $item->code, 'name' => (string) $item->name])->all(),
                'medicines' => $khanza->table('databarang')->where('status', '1')->orderBy('nama_brng')->orderBy('kode_brng')
                    ->get(['kode_brng as code', 'nama_brng as name', 'kode_sat as unit'])
                    ->map(fn (object $item) => ['code' => (string) $item->code, 'name' => (string) $item->name, 'unit' => (string) $item->unit])->all(),
                'directions' => $khanza->table('master_aturan_pakai')->whereNotNull('aturan')->where('aturan', '<>', '')
                    ->distinct()->orderBy('aturan')->pluck('aturan')
                    ->map(fn (string $text) => ['code' => $text, 'name' => $text])->all(),
            };
        });
    }

    /** @return array{depot: string|null, items: array<string, float>} */
    public function stock(string $clinicCode): array
    {
        $khanza = DB::connection('khanza');
        $depot = config('simrs.pharmacy.depot')
            ?: $khanza->table('set_depo_ralan')->where('kd_poli', $clinicCode)->value('kd_bangsal')
            ?: $khanza->table('set_lokasi')->value('kd_bangsal');

        return $this->stockForDepot($depot);
    }

    /** @return array{depot: string|null, items: array<string, float>} */
    public function stockForDepot(?string $depot): array
    {
        if (! filled($depot)) {
            return ['depot' => null, 'items' => []];
        }

        $batchCondition = config('simrs.pharmacy.batch_stock') ? '<>' : '=';
        $stock = DB::connection('khanza')->table('gudangbarang')
            ->where('kd_bangsal', $depot)
            ->where('no_batch', $batchCondition, '')
            ->where('no_faktur', $batchCondition, '')
            ->groupBy('kode_brng')
            ->selectRaw('kode_brng, SUM(stok) AS quantity')
            ->pluck('quantity', 'kode_brng')
            ->map(fn ($quantity): float => (float) $quantity)
            ->all();

        return ['depot' => (string) $depot, 'items' => $stock];
    }

    public function nextPrescriptionNumber(string $date): ?string
    {
        $prefix = str_replace('-', '', $date);
        $last = 0;
        $numbers = DB::connection('khanza')->table('resep_obat')
            ->whereBetween('no_resep', [$prefix.'0000', $prefix.'9999'])
            ->pluck('no_resep');

        foreach ($numbers as $number) {
            if (preg_match('/\A'.preg_quote($prefix, '/').'([0-9]{4})\z/', $number, $matches) === 1) {
                $last = max($last, (int) $matches[1]);
            }
        }

        return $last < 9999 ? $prefix.sprintf('%04d', $last + 1) : null;
    }
}
