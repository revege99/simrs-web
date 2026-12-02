<?php

namespace App\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class KioskRegions
{
    private const ROOT = 'https://www.emsifa.com/api-wilayah-indonesia/api';

    public function options(string $level, ?string $parent): array
    {
        $requiredLength = match ($level) {
            'provinces' => null,
            'regencies' => 2,
            'districts' => 4,
            'villages' => 7,
        };
        if ($requiredLength !== null && (! ctype_digit($parent ?? '') || strlen($parent) !== $requiredLength)) {
            throw ValidationException::withMessages(['parent' => 'Pilih wilayah induk yang valid.']);
        }
        $path = $requiredLength === null ? 'provinces.json' : $level.'/'.$parent.'.json';

        return Cache::remember('kiosk:regions:'.$path, now()->addDays(7), function () use ($path): array {
            $rows = Http::acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(8)->get(self::ROOT.'/'.$path)->throw()->json();
            if (! is_array($rows) || ! array_is_list($rows)) {
                throw new RuntimeException('Daftar wilayah tidak valid.');
            }

            return array_values(array_filter($rows, fn (array $row): bool => filled($row['id'] ?? null) && filled($row['name'] ?? null)));
        });
    }

    public function address(array $address): array
    {
        return [
            'province_name' => $this->name('provinces', null, $address['province_id']),
            'regency_name' => $this->name('regencies', $address['province_id'], $address['regency_id']),
            'district_name' => $this->name('districts', $address['regency_id'], $address['district_id']),
            'village_name' => $this->name('villages', $address['district_id'], $address['village_id']),
            'alamat_detail' => $address['alamat_detail'],
        ];
    }

    private function name(string $level, ?string $parent, string $id): string
    {
        $name = collect($this->options($level, $parent))->first(fn (array $row): bool => (string) $row['id'] === $id)['name'] ?? null;
        if (! is_string($name) || trim($name) === '' || mb_strlen($name) > ($level === 'provinces' ? 30 : 60)) {
            throw ValidationException::withMessages(['region' => 'Pilihan wilayah tidak sesuai. Pilih kembali dari provinsi.']);
        }

        return $name;
    }
}
