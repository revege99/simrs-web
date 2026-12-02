<?php

namespace App\Actions;

use RuntimeException;

class BpjsResponseDecoder
{
    public function decode(mixed $response, string $keyMaterial): array
    {
        if (! is_string($response) || strlen($response) > 350000 || ($cipher = base64_decode($response, true)) === false) {
            throw new RuntimeException('Invalid encrypted response.');
        }

        $key = hash('sha256', $keyMaterial, true);
        $compressed = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr($key, 0, 16));
        if (! is_string($compressed)) {
            throw new RuntimeException('Invalid encrypted response.');
        }

        $decoded = json_decode($this->decompress($compressed), true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Invalid BPJS response data.');
        }

        return $decoded;
    }

    private function decompress(string $input): string
    {
        $input = str_replace(' ', '+', $input);
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+-$';
        $position = 0;
        $remaining = 0;
        $symbol = 0;
        $read = static function (int $bits) use ($input, $alphabet, &$position, &$remaining, &$symbol): int {
            $value = 0;
            for ($bit = 0; $bit < $bits; $bit++) {
                if ($remaining === 0) {
                    $symbol = isset($input[$position]) ? strpos($alphabet, $input[$position++]) : false;
                    if ($symbol === false) {
                        throw new RuntimeException('Invalid compressed response.');
                    }
                    $remaining = 6;
                }
                $value |= (($symbol >> --$remaining) & 1) << $bit;
            }

            return $value;
        };

        $initial = $read(2);
        if ($initial > 1) {
            throw new RuntimeException('Empty compressed response.');
        }
        $previous = pack('v', $read($initial === 0 ? 8 : 16));
        $dictionary = [3 => $previous];
        $next = 4;
        $bits = 3;
        $growth = 4;
        $output = $previous;
        while (strlen($output) <= 262144) {
            $code = $read($bits);
            if ($code === 2) {
                return mb_convert_encoding($output, 'UTF-8', 'UTF-16LE');
            }
            if ($code < 2) {
                $dictionary[$next] = pack('v', $read($code === 0 ? 8 : 16));
                $code = $next++;
                if (--$growth === 0) {
                    $growth = 1 << $bits++;
                }
            }
            $entry = $dictionary[$code] ?? ($code === $next ? $previous.substr($previous, 0, 2) : null);
            if ($entry === null) {
                throw new RuntimeException('Invalid compressed response.');
            }
            $output .= $entry;
            $dictionary[$next++] = $previous.substr($entry, 0, 2);
            $previous = $entry;
            if (--$growth === 0) {
                $growth = 1 << $bits++;
            }
        }

        throw new RuntimeException('Compressed response exceeds the limit.');
    }
}
