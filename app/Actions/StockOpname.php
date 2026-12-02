<?php

namespace App\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOpname
{
    public function locations(): array
    {
        return DB::connection('khanza')->table('bangsal')->where('status', '1')->orderBy('nm_bangsal')
            ->pluck('nm_bangsal', 'kd_bangsal')->all();
    }

    public function refreshCatalog(): void
    {
        Cache::forget($this->cacheKey());
    }

    private function cacheKey(): string
    {
        $db = DB::connection('khanza');

        return 'stock-opname:catalog:v1:'.hash('sha256', $db->getConfig('host').'|'.$db->getDatabaseName());
    }

    public function inventory(?string $location): array
    {
        $db = DB::connection('khanza');
        if ($location !== null && ! $db->table('bangsal')->where('kd_bangsal', $location)->where('status', '1')->exists()) {
            throw ValidationException::withMessages(['location' => 'Pilih lokasi aktif.']);
        }
        $catalog = Cache::remember($this->cacheKey(), now()->addHours(12), fn (): array => $db->table('databarang as item')
            ->leftJoin('jenis as type', 'type.kdjns', '=', 'item.kdjns')
            ->leftJoin('kodesatuan as unit', 'unit.kode_sat', '=', 'item.kode_sat')
            ->where('item.status', '1')->orderBy('item.nama_brng')->orderBy('item.kode_brng')
            ->get(['item.kode_brng as code', 'item.nama_brng as name', 'type.nama as type', 'unit.satuan as unit', 'item.dasar as price'])
            ->map(fn (object $item): array => (array) $item)->all());
        $stocks = $location === null ? [] : $db->table('gudangbarang')->where('kd_bangsal', $location)
            ->where('no_batch', '')->where('no_faktur', '')->pluck('stok', 'kode_brng')->all();

        return array_map(fn (array $item): array => $item + [
            'stock' => $location === null ? null : (float) ($stocks[$item['code']] ?? 0),
        ], $catalog);
    }

    public function save(string $date, string $location, string $note, array $counts, string $operator): int
    {
        if (config('simrs.pharmacy.batch_stock')) {
            throw ValidationException::withMessages(['opname' => 'Opname berbasis batch perlu diproses melalui Khanza Desktop.']);
        }

        $db = DB::connection('khanza');
        // Lock inventory in the same order for every submission.
        usort($counts, fn (array $a, array $b): int => strcmp($a['code'], $b['code']));
        $postedAt = now('Asia/Jakarta');
        $db->transaction(function () use ($db, $date, $location, $note, $counts, $operator, $postedAt): void {
            if (! $db->table('bangsal')->where('kd_bangsal', $location)->where('status', '1')->lockForUpdate()->first(['kd_bangsal'])) {
                throw ValidationException::withMessages(['location' => 'Pilih lokasi aktif.']);
            }
            foreach ($counts as $count) {
                $code = $count['code'];
                $item = $db->table('databarang')->where('kode_brng', $code)->where('status', '1')->lockForUpdate()->first(['dasar']);
                if ($item === null || ! is_numeric($item->dasar) || (float) $item->dasar < 0) {
                    throw ValidationException::withMessages(['opname' => 'Barang '.$code.' sudah tidak aktif atau harga dasar belum tersedia.']);
                }
                $key = ['kode_brng' => $code, 'kd_bangsal' => $location, 'no_batch' => '', 'no_faktur' => ''];
                $balances = $db->table('gudangbarang')->where('kode_brng', $code)->where('kd_bangsal', $location)
                    ->lockForUpdate()->get(['stok', 'no_batch', 'no_faktur']);
                if ($balances->contains(fn (object $row): bool => $row->no_batch !== '' || $row->no_faktur !== '')) {
                    throw ValidationException::withMessages(['opname' => 'Barang '.$code.' memiliki stok batch di lokasi ini.']);
                }
                $previous = (float) ($balances->first()->stok ?? 0);
                $price = (float) $item->dasar;
                if ($previous !== (float) $count['stock'] || $price !== (float) $count['price']) {
                    throw ValidationException::withMessages(['opname' => 'Stok atau harga '.$code.' sudah berubah. Segarkan daftar dan periksa kembali.']);
                }
                $identity = $key + ['tanggal' => $date];
                if ($db->table('opname')->where($identity)->lockForUpdate()->first(['kode_brng'])) {
                    throw ValidationException::withMessages(['opname' => 'Barang '.$code.' sudah diopname pada tanggal dan lokasi ini.']);
                }
                $real = (float) $count['qty'];
                $missing = max(0, $previous - $real);
                $extra = max(0, $real - $previous);
                $db->table('opname')->insert($identity + [
                    'h_beli' => $price, 'stok' => $previous, 'real' => $real, 'selisih' => $missing, 'lebih' => $extra,
                    'nomihilang' => $missing * $price, 'nomilebih' => $extra * $price, 'keterangan' => $note,
                ]);
                $db->table('gudangbarang')->upsert([$key + ['stok' => $real]], array_keys($key), ['stok']);
                $db->table('riwayat_barang_medis')->insert($key + [
                    'stok_awal' => $previous, 'masuk' => $real, 'keluar' => 0, 'stok_akhir' => $real, 'posisi' => 'Opname',
                    'tanggal' => $postedAt->toDateString(), 'jam' => $postedAt->format('H:i:s'),
                    'petugas' => $operator, 'status' => 'Simpan', 'keterangan' => $note,
                ]);
            }
        }, attempts: 3);

        return count($counts);
    }
}
