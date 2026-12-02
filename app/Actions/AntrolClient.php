<?php

namespace App\Actions;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class AntrolClient
{
    public function clinics(string $date, int $userId, ?string $clientIp): array
    {
        return $this->reference('/ref/poli/tanggal/'.$date, 'Referensi Poli', $userId, $clientIp, $this->rows(...));
    }

    public function doctorSchedules(string $date, int $userId, ?string $clientIp): array
    {
        $clinics = $this->clinics($date, $userId, $clientIp);
        $result = array_diff_key($clinics, ['rows' => true]) + ['doctors' => [], 'failures' => []];
        if ($clinics['outcome'] !== 'success') {
            return $result;
        }

        foreach (array_column($clinics['rows'], 'name', 'code') as $clinic => $clinicName) {
            $clinic = (string) $clinic;
            $request = $this->reference('/ref/dokter/kodepoli/'.rawurlencode($clinic).'/tanggal/'.$date,
                'Referensi Jadwal Dokter', $userId, $clientIp, $this->doctorRows(...));
            if ($request['outcome'] === 'success') {
                foreach ($request['rows'] as $doctor) {
                    $result['doctors'][] = $doctor + ['unit_code' => $clinic, 'unit_name' => $clinicName];
                }
            } else {
                $result['failures'][] = ['clinic' => $clinic, 'reference' => $request['reference']];
            }
        }

        return $result;
    }

    private function reference(string $path, string $operation, int $userId, ?string $clientIp, callable $parseRows): array
    {
        $start = hrtime(true);
        $timestamp = (string) now()->timestamp;
        $log = [
            'reference' => (string) Str::uuid(), 'user_id' => $userId, 'client_ip' => $clientIp,
            'service' => 'Antrol', 'operation' => $operation, 'method' => 'GET',
            'url' => '{base-url}'.$path, 'http_status' => null, 'bpjs_code' => null, 'payload' => null,
            'headers' => json_encode([
                'x-cons-id' => '[disamarkan]', 'x-timestamp' => $timestamp,
                'x-signature' => '[disamarkan]', 'user_key' => '[disamarkan]',
            ], JSON_THROW_ON_ERROR),
            'outcome' => 'configuration_error',
        ];
        $rows = [];

        try {
            $settings = $this->configuration();
            if ($settings !== null) {
                $log['url'] = rtrim($settings['antrol_url'], '/').$path;
                $response = Http::withHeaders([
                    'x-cons-id' => $settings['consumer_id'],
                    'x-timestamp' => $timestamp,
                    'x-signature' => base64_encode(hash_hmac('sha256', $settings['consumer_id'].'&'.$timestamp, $settings['secret_key'], true)),
                    'user_key' => $settings['antrol_user_key'],
                ])->withoutRedirecting()->connectTimeout(5)->timeout(12)->get($log['url']);

                $log['http_status'] = $response->status();
                $code = $response->json('metadata.code') ?? $response->json('metaData.code');
                $log['bpjs_code'] = preg_match('/^[0-9]{1,3}$/', (string) (is_scalar($code) ? $code : '')) ? (int) $code : null;
                $log['outcome'] = $response->successful() ? 'bpjs_error' : 'http_error';
                if ($response->successful() && in_array($log['bpjs_code'], [1, 200], true)) {
                    $log['outcome'] = 'decode_error';
                    $data = $response->json('response');
                    if (is_string($data)) {
                        $data = (new BpjsResponseDecoder)->decode($data, $settings['consumer_id'].$settings['secret_key'].$timestamp);
                    }
                    $rows = $parseRows($data);
                    $log['outcome'] = 'success';
                }
            }
        } catch (DecryptException) {
            $log['outcome'] = 'configuration_error';
        } catch (ConnectionException) {
            $log['outcome'] = 'connection_error';
        } catch (RuntimeException $exception) {
            if ($log['outcome'] !== 'decode_error') {
                throw $exception;
            }
        } finally {
            $log['duration_ms'] = (int) ((hrtime(true) - $start) / 1_000_000);
            $log['created_at'] = now();
            DB::table('bridging_logs')->insert($log);
        }

        return ['rows' => $rows, 'reference' => $log['reference'], 'outcome' => $log['outcome'],
            'http_status' => $log['http_status'], 'bpjs_code' => $log['bpjs_code']];
    }

    public function ensureAddConfigured(): void
    {
        if ($this->configuration(forAdd: true) === null) {
            throw new RuntimeException('Lengkapi URL Antrol dan kredensial BPJS di menu Bridging.');
        }
    }

    public function callQueue(array $payload, int $userId, ?string $clientIp): array
    {
        $started = hrtime(true);
        $timestamp = (string) intdiv($payload['waktu'], 1000);
        $log = [
            'reference' => (string) Str::uuid(), 'user_id' => $userId, 'client_ip' => $clientIp,
            'service' => 'Antrol', 'operation' => 'Panggil Antrean', 'method' => 'POST',
            'url' => '{base-url}/antrean/panggil',
            'headers' => json_encode(['x-cons-id' => '[disamarkan]', 'x-timestamp' => $timestamp,
                'x-signature' => '[disamarkan]', 'user_key' => '[disamarkan]', 'Content-Type' => 'application/json'], JSON_THROW_ON_ERROR),
            'payload' => json_encode(array_replace($payload, ['nomorkartu' => '[disamarkan]']), JSON_THROW_ON_ERROR),
            'response' => null, 'http_status' => null, 'bpjs_code' => null, 'outcome' => 'configuration_error',
        ];
        $message = 'Konfigurasi Antrol belum lengkap.';
        try {
            $settings = $this->configuration();
            if ($settings !== null) {
                $base = preg_replace('~/antrean/(?:add|panggil)$~i', '', rtrim($settings['antrol_url'], '/'));
                $log['url'] = $base.'/antrean/panggil';
                $response = Http::withHeaders([
                    'x-cons-id' => $settings['consumer_id'],
                    'x-timestamp' => $timestamp,
                    'x-signature' => base64_encode(hash_hmac('sha256', $settings['consumer_id'].'&'.$timestamp, $settings['secret_key'], true)),
                    'user_key' => $settings['antrol_user_key'],
                ])->withoutRedirecting()->connectTimeout(5)->timeout(12)->post($log['url'], $payload);
                $log['http_status'] = $response->status();
                $metadata = $response->json('metadata') ?? $response->json('metaData') ?? [];
                $code = filter_var($metadata['code'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]);
                $log['bpjs_code'] = $code === false ? null : $code;
                $remoteMessage = is_string($metadata['message'] ?? null) ? trim($metadata['message']) : '';
                $log['outcome'] = match (true) {
                    preg_match('/data\s+(?:antrean\s+)?(?:tidak|belum)\s+ditemukan/i', $remoteMessage) === 1 => 'not_found',
                    $response->successful() && in_array($code, [1, 200], true) => 'success',
                    $response->serverError() || $response->successful() && $code === false => 'uncertain',
                    default => 'rejected',
                };
                $message = match ($log['outcome']) {
                    'success' => 'OK',
                    'not_found' => 'Data tidak ditemukan',
                    'uncertain' => 'Respons Antrol belum dapat dipastikan.',
                    default => 'Antrol menolak pengiriman.',
                };
                $log['response'] = json_encode([
                    'metadata' => ['code' => $log['bpjs_code'], 'message' => $message],
                    'response' => $response->json('response') === null ? null : '[disamarkan]',
                ], JSON_THROW_ON_ERROR);
            }
        } catch (DecryptException) {
            $message = 'Kredensial Antrol belum dapat dibaca.';
        } catch (ConnectionException) {
            $log['outcome'] = 'uncertain';
            $message = 'Koneksi Antrol terputus. Hasil pengiriman belum pasti.';
        } finally {
            $log['duration_ms'] = (int) ((hrtime(true) - $started) / 1_000_000);
            $log['created_at'] = now();
            DB::table('bridging_logs')->insert($log);
        }

        return ['outcome' => $log['outcome'], 'code' => $log['bpjs_code'], 'message' => $message, 'reference' => $log['reference']];
    }

    public function addQueue(array $payload): Response
    {
        $settings = $this->configuration(forAdd: true);
        if ($settings === null) {
            throw new RuntimeException('Konfigurasi Antrol belum lengkap.');
        }
        $url = rtrim($settings['antrol_url'], '/');
        if (! str_ends_with($url, '/antrean/add')) {
            $url .= '/antrean/add';
        }
        $timestamp = (string) now()->timestamp;

        return Http::withHeaders([
            'X-cons-id' => $settings['consumer_id'],
            'X-timestamp' => $timestamp,
            'X-signature' => base64_encode(hash_hmac('sha256', $settings['consumer_id'].'&'.$timestamp, $settings['secret_key'], true)),
            'user_key' => $settings['antrol_user_key'],
            'X-authorization' => 'Basic '.base64_encode($settings['username'].':'.$settings['password'].':'.$settings['application_code']),
        ])->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(60)->post($url, $payload);
    }

    private function configuration(bool $forAdd = false): ?array
    {
        $keys = ['antrol_url', 'consumer_id', 'secret_key', 'antrol_user_key'];
        if ($forAdd) {
            array_push($keys, 'username', 'password', 'application_code');
        }
        $settings = DB::table('bridging_settings')->whereIn('name', $keys)->pluck('encrypted_value', 'name')
            ->map(Crypt::decryptString(...))->all();
        foreach ($keys as $key) {
            if (! filled($settings[$key] ?? null)) {
                return null;
            }
        }

        $url = parse_url($settings['antrol_url']);
        if (! ctype_digit($settings['consumer_id']) || str_contains($settings['antrol_url'], '\\')
            || ($url['scheme'] ?? null) !== 'https' || empty($url['host'])
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])) {
            return null;
        }

        return $settings;
    }

    private function rows(mixed $data): array
    {
        $rows = is_array($data) ? ($data['list'] ?? $data) : null;
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new RuntimeException('Invalid Antrol clinic list.');
        }

        $clinics = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_scalar($row['kodepoli'] ?? null) || (string) $row['kodepoli'] === '' || ! is_string($row['namapoli'] ?? null)) {
                throw new RuntimeException('Invalid Antrol clinic.');
            }
            $clinics[] = [
                'code' => (string) $row['kodepoli'],
                'name' => $row['namapoli'],
                'subcode' => is_scalar($row['kdsubspesialis'] ?? null) ? (string) $row['kdsubspesialis'] : '',
                'subname' => is_string($row['nmsubspesialis'] ?? null) ? $row['nmsubspesialis'] : '',
            ];
        }

        return $clinics;
    }

    private function doctorRows(mixed $data): array
    {
        $rows = is_array($data) ? ($data['list'] ?? $data) : null;
        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new RuntimeException('Invalid Antrol doctor list.');
        }

        $doctors = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_scalar($row['kodedokter'] ?? null) || ! is_string($row['namadokter'] ?? null)) {
                throw new RuntimeException('Invalid Antrol doctor.');
            }
            $doctors[] = [
                'code' => (string) $row['kodedokter'],
                'name' => $row['namadokter'],
                'hours' => is_scalar($row['jampraktek'] ?? null) ? (string) $row['jampraktek'] : '',
                'capacity' => is_scalar($row['kapasitas'] ?? null) ? (string) $row['kapasitas'] : '',
            ];
        }

        return $doctors;
    }
}
