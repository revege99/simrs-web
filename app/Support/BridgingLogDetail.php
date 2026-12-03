<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;

class BridgingLogDetail
{
    public static function seal(mixed $detail): string
    {
        $json = json_encode($detail, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        return json_encode(['encrypted_detail' => Crypt::encryptString($json)], JSON_THROW_ON_ERROR);
    }

    public static function response(Response $response): string
    {
        return self::seal($response->json() ?? $response->body());
    }

    public static function display(?string $stored, string $fallback): string
    {
        if ($stored === null) {
            return $fallback;
        }
        $detail = json_decode($stored, true);
        if (is_string($detail['encrypted_detail'] ?? null)) {
            try {
                $detail = json_decode(Crypt::decryptString($detail['encrypted_detail']), true);
            } catch (DecryptException) {
                return 'Detail log tidak dapat dibuka dengan kunci aplikasi saat ini.';
            }
        }

        return is_string($detail) ? $detail : (json_encode($detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: $fallback);
    }
}
