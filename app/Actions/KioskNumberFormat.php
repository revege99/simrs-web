<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KioskNumberFormat
{
    public const DEFAULTS = ['rm_digits' => 6, 'rm_use_separator' => true, 'rm_separator' => '-', 'rm_groups' => '2-2-2'];

    public function settings(): array
    {
        $row = DB::connection('khanza')->table('kiosk_configurations')->where('id', 1)->first();

        return $row === null ? self::DEFAULTS : [
            'rm_digits' => (int) $row->rm_digits, 'rm_use_separator' => (bool) $row->rm_use_separator,
            'rm_separator' => $row->rm_separator, 'rm_groups' => $row->rm_groups,
        ];
    }

    public function save(array $settings): void
    {
        $groups = array_map('intval', explode('-', $settings['rm_groups']));
        if ($settings['rm_use_separator'] && (count($groups) < 2
            || array_sum($groups) !== $settings['rm_digits'] || $settings['rm_digits'] + count($groups) - 1 > 15)) {
            throw ValidationException::withMessages(['groups' => 'Jumlah digit kelompok harus sesuai dan panjang akhir maksimal 15 karakter.']);
        }
        DB::connection('khanza')->table('kiosk_configurations')->upsert(
            [['id' => 1] + $settings],
            ['id'], array_keys($settings),
        );
    }

    public function format(int $number, array $settings): string
    {
        if ($number < 1 || strlen((string) $number) > $settings['rm_digits']) {
            throw ValidationException::withMessages(['no_rkm_medis' => 'Urutan nomor rekam medis sudah mencapai batas.']);
        }
        $digits = str_pad((string) $number, $settings['rm_digits'], '0', STR_PAD_LEFT);
        if (! $settings['rm_use_separator']) {
            return $digits;
        }
        $offset = 0;
        $parts = [];
        foreach (explode('-', $settings['rm_groups']) as $size) {
            $parts[] = substr($digits, $offset, (int) $size);
            $offset += (int) $size;
        }

        return implode($settings['rm_separator'], $parts);
    }

    public function number(string $value): int
    {
        $digits = str_replace(['-', '.', '/'], '', $value);
        if (! preg_match('/^\d{1,15}$/D', $digits)) {
            throw ValidationException::withMessages(['no_rkm_medis' => 'Pencatat nomor RM tidak valid. Silakan hubungi petugas.']);
        }

        return (int) $digits;
    }
}
