<?php

namespace App\Actions;

use App\Support\BpjsRequestLog;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PcareClient
{
    public function icareHistory(string $card, string $username, string $password): ?string
    {
        $started = hrtime(true);
        $url = 'https://apijkn.bpjs-kesehatan.go.id/wsihs/api/pcare/validate';
        $payload = ['param' => $card];
        $log = [
            'reference' => (string) Str::uuid(), 'user_id' => auth()->id(), 'client_ip' => request()->ip(),
            'service' => 'PCare', 'operation' => 'CPPT Cek iCare', 'method' => 'POST', 'url' => $url,
        ];
        $outcome = 'configuration_error';

        try {
            $settings = $this->configuration(['username' => $username, 'password' => $password]);
            if ($settings === null) {
                return null;
            }

            $timestamp = (string) now()->timestamp;
            $headers = $this->headers($settings, $timestamp);
            $response = BpjsRequestLog::send($log, $headers, $payload, timeout: 15);
            $metadata = $response->json('metaData') ?? $response->json('metadata');
            $code = (int) ($metadata['code'] ?? 0);
            $outcome = $response->successful() ? 'bpjs_error' : 'http_error';
            if (! $response->successful() || $code !== 200) {
                $message = $response->json('response.0.message') ?? $response->json('response.message') ?? ($metadata['message'] ?? null);
                $message = is_string($message) ? Str::squish(strip_tags($message)) : '';
                if ($message !== '') {
                    throw ValidationException::withMessages(['icare' => Str::limit($message, 250)]);
                }

                return null;
            }

            $outcome = 'decode_error';
            $result = app(BpjsResponseDecoder::class)->decode($response->json('response'), $settings['consumer_id'].$settings['secret_key'].$timestamp);
            $historyUrl = $result['url'] ?? null;
            $outcome = 'invalid_url';
            if (! is_string($historyUrl) || ! $this->isIcareHistoryUrl($historyUrl)) {
                return null;
            }

            $outcome = 'success';

            return $historyUrl;
        } catch (ConnectionException) {
            $outcome = 'connection_error';

            return null;
        } catch (DecryptException|RuntimeException) {
            return null;
        } finally {
            $log['outcome'] = $outcome;
            BpjsRequestLog::store($log, $started);
        }
    }

    private function isIcareHistoryUrl(string $url): bool
    {
        if (preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, '\\')) {
            return false;
        }

        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || strtolower($parts['host'] ?? '') !== 'mobile-faskes.bpjs-kesehatan.go.id'
            || ($parts['port'] ?? 443) !== 443 || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || strcasecmp($parts['path'] ?? '', '/IHS/historyfaskes') !== 0) {
            return false;
        }

        parse_str($parts['query'] ?? '', $query);

        return is_string($query['token'] ?? null) && filled($query['token']);
    }

    public function participant(string $type, string $number, int $userId, ?string $clientIp): array
    {
        $path = $type === 'nik' ? 'peserta/nik/' : 'peserta/';
        $reference = (string) Str::uuid();
        $start = hrtime(true);
        $timestamp = (string) now()->timestamp;
        $log = [
            'reference' => $reference, 'user_id' => $userId, 'client_ip' => $clientIp,
            'service' => 'PCare', 'operation' => 'Cek Peserta', 'method' => 'GET',
            'url' => '{base-url}/'.$path.'{nomor}',
            'http_status' => null, 'bpjs_code' => null, 'outcome' => 'configuration_error',
        ];
        $participant = null;

        try {
            $settings = $this->configuration();
            if ($settings !== null) {
                $base = rtrim($settings['pcare_url'], '/');
                $log['url'] = $base.'/'.$path.rawurlencode($number);
                $headers = $this->headers($settings, $timestamp);
                $response = BpjsRequestLog::send($log, $headers, timeout: 12);
                $log['outcome'] = $response->successful() ? 'bpjs_error' : 'http_error';
                if ($response->successful() && $log['bpjs_code'] === 200) {
                    $log['outcome'] = 'decode_error';
                    $participant = $this->decode($response->json('response'), $settings, $timestamp);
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
            BpjsRequestLog::store($log, $start);
        }

        return ['reference' => $reference, 'outcome' => $log['outcome'], 'http_status' => $log['http_status'],
            'bpjs_code' => $log['bpjs_code'], 'participant' => $participant];
    }

    public function ensureConfigured(): void
    {
        if ($this->configuration() === null) {
            throw new RuntimeException('Lengkapi konfigurasi PCare di menu Bridging.');
        }
    }

    public function prolanis(string $type, string $number): ?array
    {
        $participant = $this->lookupParticipant($type, $number, 'Sinkron Prolanis');

        return $participant === null ? null : $this->programs($participant);
    }

    public function kioskParticipant(string $type, string $number): ?array
    {
        $participant = $this->lookupParticipant($type, $number, 'Anjungan Cek Peserta');
        if ($participant === null) {
            return null;
        }
        $birth = (string) ($participant['tglLahir'] ?? '');
        $date = date_create_immutable_from_format('!d-m-Y', $birth) ?: date_create_immutable_from_format('!Y-m-d', $birth);
        $active = $participant['aktif'] ?? data_get($participant, 'statusPeserta.keterangan');
        $gender = strtoupper(trim((string) ($participant['sex'] ?? $participant['jenisKelamin'] ?? $participant['jnsKelamin'] ?? '')));
        $nik = $this->participantIdentifier($participant, ['noKTP', 'nik']);
        $card = $this->participantIdentifier($participant, ['noKartu', 'noka']);

        return $this->programs($participant) + [
            'nik' => $nik ?? ($type === 'nik' ? $number : ''),
            'noka' => $card ?? ($type === 'noka' ? $number : ''),
            'nama' => trim((string) ($participant['nama'] ?? '')),
            'tanggal_lahir' => $date && in_array($birth, [$date->format('d-m-Y'), $date->format('Y-m-d')], true) ? $date->format('Y-m-d') : null,
            'jenis_kelamin' => match ($gender) {
                'P', 'PEREMPUAN', 'WANITA' => 'P',
                'L', 'LAKI-LAKI', 'PRIA' => 'L',
                default => null,
            },
            'no_hp' => trim((string) ($participant['noHP'] ?? $participant['noTelepon'] ?? '')),
            'fktp_kode' => (string) (data_get($participant, 'kdProviderPst.kdProvider') ?? data_get($participant, 'providerPst.kdProvider') ?? data_get($participant, 'faskes.kdProvider') ?? ''),
            'fktp_nama' => (string) (data_get($participant, 'kdProviderPst.nmProvider') ?? data_get($participant, 'providerPst.nmProvider') ?? data_get($participant, 'faskes.nmProvider') ?? ''),
            'aktif' => in_array(strtolower(trim((string) $active)), ['1', 'true', 'aktif', 'active'], true),
        ];
    }

    private function participantIdentifier(array $participant, array $fields): ?string
    {
        foreach ($fields as $field) {
            $value = $participant[$field] ?? null;
            if (is_string($value) || is_int($value)) {
                $value = trim((string) $value);
                if ($value !== '' && $value !== '-') {
                    return $value;
                }
            }
        }

        return null;
    }

    public function bridgingParticipant(string $number): ?array
    {
        $participant = $this->lookupParticipant('noka', $number, 'CPPT Cek Peserta');
        $card = $participant['noKartu'] ?? null;
        if (! is_string($card) || trim($card) !== $number) {
            return null;
        }

        $type = data_get($participant, 'jnsPeserta.nama');
        $sex = $participant['sex'] ?? null;
        $status = $participant['ketAktif'] ?? null;
        $provider = data_get($participant, 'kdProviderPst.kdProvider') ?? data_get($participant, 'providerPst.kdProvider');

        return [
            'card' => trim($card),
            'type' => is_string($type) ? trim($type) : '',
            'gender' => match (is_string($sex) ? strtoupper(trim($sex)) : '') {
                'P' => 'Perempuan',
                'L' => 'Laki-laki',
                default => '',
            },
            'status' => is_string($status) ? trim($status) : '',
            'provider' => is_string($provider) ? trim($provider) : '',
        ];
    }

    public function sendBridging(string $endpoint, array $payload, array &$log): array
    {
        $settings = $this->configuration() ?? throw new RuntimeException('Konfigurasi PCare belum lengkap.');
        $timestamp = (string) now()->timestamp;
        $headers = $this->headers($settings, $timestamp);
        $headers['Content-Type'] = 'text/plain';
        $path = $endpoint === 'kunjungan' ? 'kunjungan/V1' : $endpoint;
        $log['url'] = $this->pcareRoot($settings['pcare_url']).'/'.$path;
        $method = $log['method'];
        $response = BpjsRequestLog::send($log, $headers, $payload);
        $metadata = $response->json('metaData') ?? $response->json('metadata');
        $code = (int) ($metadata['code'] ?? 0);
        $body = $response->json('response');
        $field = $endpoint === 'pendaftaran' ? 'noUrut' : 'noKunjungan';
        $decodeFailed = false;
        if (is_string($body)) {
            $cipher = base64_decode($body, true);
            $encrypted = is_string($cipher) && strlen($cipher) >= 16 && strlen($cipher) % 16 === 0
                && preg_match('/^[A-Za-z0-9+\/=]+$/D', $body) === 1;
            if ($encrypted || ($response->successful() && $code === 201)) {
                try {
                    $body = app(BpjsResponseDecoder::class)->decode($body, $settings['consumer_id'].$settings['secret_key'].$timestamp);
                } catch (RuntimeException) {
                    $decodeFailed = true;
                    if ($encrypted) {
                        $body = null;
                    }
                }
            }
        }
        $entries = is_array($body) && array_is_list($body) ? $body : [$body];
        $identifier = null;
        $message = is_string($metadata['message'] ?? null) ? $metadata['message'] : '';
        $responseMessages = [$message, ...$this->bridgingResponseMessages($body, $field)];
        $hasFieldFeedback = false;
        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $identifier ??= $entry[$field] ?? (($entry['field'] ?? null) === $field ? ($entry['message'] ?? null) : null);
            if (is_string($entry['message'] ?? null)) {
                $message .= ' '.$entry['message'];
                if (($entry['field'] ?? null) !== $field && filled($entry['message'])) {
                    $hasFieldFeedback = $hasFieldFeedback || (is_string($entry['field'] ?? null) && filled($entry['field']));
                }
            }
        }
        $identifier = is_string($identifier) || is_int($identifier) ? trim((string) $identifier) : '';
        $confirmed = $response->successful() && $code === 201 && self::validBridgingIdentifier($field, $identifier);
        if ($method === 'PUT') {
            $expected = $payload['noKunjungan'];
            $confirmed = ! $decodeFailed && $response->successful() && (
                ($code === 200 && ($identifier === '' || $identifier === $expected))
                || ($code === 201 && $identifier === $expected)
            );
            $identifier = $expected;
        }
        $duplicate = in_array(409, [$response->status(), $code], true)
            || preg_match('/sudah\s+(?:pernah\s+)?(?:terdaftar|didaftar|mendaftar|ada)|already\s+(?:registered|exists)/i', $message);
        $hasValidationFeedback = $hasFieldFeedback && (
            in_array($response->status(), [400, 412, 422], true) || in_array($code, [400, 412, 422], true)
        );
        $rejected = $hasValidationFeedback || in_array($response->status(), [400, 401, 403, 404, 422, 429], true)
            || ($response->successful() && in_array($code, [203, 400, 401, 403, 404, 422, 429], true));
        $feedback = array_filter(array_map(
            static fn (string $text): string => trim(str_replace(['<', '>'], '', strip_tags($text))),
            $responseMessages,
        ), static fn (string $text): bool => $text !== '');

        return [
            'state' => match (true) {
                $confirmed => 'success',
                $hasValidationFeedback => 'rejected',
                (bool) $duplicate => 'duplicate',
                $rejected => 'rejected',
                default => 'uncertain',
            },
            'identifier' => $confirmed ? $identifier : null,
            'http_status' => $response->status(),
            'bpjs_code' => $code > 0 && $code < 1000 ? $code : null,
            'response_message' => $feedback === [] ? null : Str::limit(implode(' · ', array_unique($feedback)), 1200),
        ];
    }

    /** @return list<string> */
    private function bridgingResponseMessages(mixed $body, string $identifierField): array
    {
        if (is_string($body)) {
            return [$body];
        }

        if (! is_array($body)) {
            return [];
        }

        $messages = [];
        foreach ($body as $key => $value) {
            if (is_int($key) || in_array($key, ['message', 'messages', 'error', 'errors', 'detail', 'details'], true)) {
                if ($key === 'message' && ($body['field'] ?? null) === $identifierField) {
                    continue;
                }

                array_push($messages, ...$this->bridgingResponseMessages($value, $identifierField));
            }
        }

        return $messages;
    }

    public function findBridgingRegistration(string $card, string $poli, string $date): ?string
    {
        $identifiers = [];
        $limit = 100;
        for ($offset = 0; $offset < 2000; $offset += $limit) {
            $page = $this->getEncryptedReference('pendaftaran/tglDaftar/'.rawurlencode($date).'/'.$offset.'/'.$limit, operation: 'Cari Pendaftaran PCare');
            $rows = $page['list'] ?? [];
            if (! is_array($rows)) {
                return null;
            }
            foreach ($rows as $row) {
                $identifier = data_get($row, 'noUrut');
                if (data_get($row, 'peserta.noKartu') === $card && data_get($row, 'poli.kdPoli') === $poli
                    && (data_get($row, 'tgldaftar') ?? data_get($row, 'tglDaftar')) === $date
                    && is_string($identifier) && self::validBridgingIdentifier('noUrut', $identifier)) {
                    $identifiers[$identifier] = $identifier;
                }
            }
            if (count($rows) < $limit) {
                return count($identifiers) === 1 ? reset($identifiers) : null;
            }
        }

        return null;
    }

    public static function validBridgingIdentifier(string $field, string $value): bool
    {
        $limit = $field === 'noUrut' ? 5 : 40;

        return strlen($value) <= $limit && preg_match('/^[A-Za-z0-9-]+$/D', $value) === 1;
    }

    /** @return array{state: string, identifier: ?string} */
    public function registerKioskVisit(array $payload): array
    {
        $started = hrtime(true);
        $log = [
            'reference' => (string) Str::uuid(), 'user_id' => null, 'client_ip' => request()->ip(),
            'service' => 'PCare', 'operation' => 'Anjungan Kunjungan Online', 'method' => 'POST',
        ];
        $outcome = 'uncertain';

        try {
            $result = $this->sendBridging('pendaftaran', $payload, $log);
            $outcome = match ($result['state']) {
                'success', 'rejected' => $result['state'],
                default => 'uncertain',
            };

            return [
                'state' => $outcome === 'success' ? 'confirmed' : $outcome,
                'identifier' => $result['identifier'],
            ];
        } catch (ConnectionException) {
            $outcome = 'connection_error';
        } catch (RuntimeException) {
            // A response that cannot be decoded may still represent an accepted registration.
        } finally {
            $log['outcome'] = $outcome;
            BpjsRequestLog::store($log, $started);
        }

        return ['state' => 'uncertain', 'identifier' => null];
    }

    private function lookupParticipant(string $type, string $number, string $operation): ?array
    {
        return $this->getEncryptedReference('peserta/'.$type.'/'.rawurlencode($number), operation: $operation);
    }

    public function doctorReferences(): array
    {
        return $this->namedReferences('dokter/0/500', 'kdDokter', 'nmDokter');
    }

    public function specialistReferences(): array
    {
        return $this->namedReferences('spesialis', 'kdSpesialis', 'nmSpesialis');
    }

    public function subspecialistReferences(string $specialistCode): array
    {
        return $this->namedReferences('spesialis/'.rawurlencode($specialistCode).'/subspesialis', 'kdSubSpesialis', 'nmSubSpesialis');
    }

    public function facilityReferences(): array
    {
        return $this->namedReferences('spesialis/sarana', 'kdSarana', 'nmSarana');
    }

    public function dischargeStatusReferences(bool $inpatient): array
    {
        return $this->namedReferences('statuspulang/rawatInap/'.($inpatient ? 'true' : 'false'),
            'kdStatusPulang', 'nmStatusPulang', contentType: 'application/json; charset=utf-8');
    }

    public function diagnosisReferences(string $query): array
    {
        return $this->namedReferences('diagnosa/'.rawurlencode($query).'/0/500',
            'kdDiag', 'nmDiag', ['nonSpesialis' => 'nonSpesialis'], 'application/json; charset=utf-8');
    }

    public function referralProviderReferences(string $subspecialistCode, string $facilityCode, string $date): array
    {
        $path = sprintf('spesialis/rujuk/subspesialis/%s/sarana/%s/tglEstRujuk/%s',
            rawurlencode($subspecialistCode), rawurlencode($facilityCode), rawurlencode($date));

        return $this->providerReferences($path);
    }

    public function specialReferralProviderReferences(string $code, string $card, string $date): array
    {
        $path = sprintf('spesialis/rujuk/khusus/%s/noKartu/%s/tglEstRujuk/%s',
            rawurlencode($code), rawurlencode($card), rawurlencode($date));

        return $this->providerReferences($path, 'application/json; charset=utf-8');
    }

    public function bloodDisorderReferralProviderReferences(string $code, string $subspecialistCode, string $card, string $date): array
    {
        $path = sprintf('spesialis/rujuk/khusus/%s/subspesialis/%s/noKartu/%s/tglEstRujuk/%s',
            rawurlencode($code), rawurlencode($subspecialistCode), rawurlencode($card), rawurlencode($date));

        return $this->providerReferences($path, 'application/json; charset=utf-8');
    }

    private function providerReferences(string $path, string $contentType = 'application/json'): array
    {
        return $this->namedReferences($path, 'kdppk', 'nmppk', [
            'class' => 'kelas',
            'branch' => 'nmkc',
            'schedule' => 'jadwal',
        ], $contentType);
    }

    private function namedReferences(string $path, string $codeField, string $nameField, array $additionalFields = [], string $contentType = 'application/json'): array
    {
        $operation = match ($codeField) {
            'kdDokter' => 'Referensi Dokter',
            'kdSpesialis' => 'Referensi Spesialis',
            'kdSubSpesialis' => 'Referensi Subspesialis',
            'kdSarana' => 'Referensi Sarana',
            'kdStatusPulang' => 'Referensi Status Pulang',
            'kdDiag' => 'Referensi Diagnosa',
            'kdppk' => 'Referensi PPK Rujukan',
            default => 'Referensi PCare',
        };
        $response = $this->getEncryptedReference($path, $contentType, $operation);
        if ($response === null) {
            return [];
        }
        if (! is_array($response['list'] ?? null)) {
            throw new RuntimeException('Respons referensi PCare tidak valid.');
        }

        $references = [];
        foreach ($response['list'] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $code = $row[$codeField] ?? null;
            $name = $row[$nameField] ?? null;
            if ((is_string($code) || is_int($code)) && is_string($name) && filled(trim((string) $code)) && filled(trim($name))) {
                $reference = ['code' => trim((string) $code), 'name' => trim($name)];
                foreach ($additionalFields as $key => $field) {
                    $value = $row[$field] ?? null;
                    $reference[$key] = $key === 'nonSpesialis'
                        ? match ($value) {
                            true, 'true', 1, '1' => true,
                            false, 'false', 0, '0' => false,
                            default => null,
                        }
                    : (is_string($value) ? trim($value) : '');
                }
                $references[] = $reference;
            }
        }

        return $references;
    }

    private function getEncryptedReference(string $path, string $contentType = 'application/json', string $operation = 'Referensi PCare'): ?array
    {
        $settings = $this->configuration();
        if ($settings === null) {
            throw new RuntimeException('Konfigurasi PCare belum lengkap.');
        }
        $timestamp = (string) now()->timestamp;
        $url = $this->pcareRoot($settings['pcare_url']).'/'.$path;
        $headers = $this->headers($settings, $timestamp);
        $headers['Content-Type'] = $contentType;
        $started = hrtime(true);
        $log = [
            'reference' => (string) Str::uuid(), 'user_id' => auth()->id(), 'client_ip' => request()->ip(),
            'service' => 'PCare', 'operation' => $operation, 'method' => 'GET', 'url' => $url, 'outcome' => 'uncertain',
        ];

        try {
            $response = BpjsRequestLog::send($log, $headers);
            $metadata = $response->json('metaData') ?? $response->json('metadata');
            if (strtoupper(trim($response->body())) === 'NO_CONTENT'
                || strtoupper(trim((string) ($metadata['message'] ?? ''))) === 'NO_CONTENT') {
                $log['outcome'] = 'no_content';

                return null;
            }
            if (! $response->successful() || (int) ($metadata['code'] ?? 0) !== 200) {
                $log['outcome'] = $response->successful() ? 'bpjs_error' : 'http_error';
                throw new RuntimeException('Lookup PCare gagal.');
            }

            $log['outcome'] = 'decode_error';
            $decoded = app(BpjsResponseDecoder::class)->decode($response->json('response'), $settings['consumer_id'].$settings['secret_key'].$timestamp);
            $log['outcome'] = 'success';

            return $decoded;
        } finally {
            BpjsRequestLog::store($log, $started);
        }
    }

    private function programs(array $participant): array
    {
        return [
            'peserta_prolanis' => $this->firstProgram($participant, ['pstProl', 'kelompokProlanis', 'pesertaProlanis', 'prolanis']),
            'peserta_prb' => $this->firstProgram($participant, ['pstPrb', 'programPRB', 'programPrb', 'pesertaPRB', 'prb']),
        ];
    }

    private function pcareRoot(string $url): string
    {
        $base = rtrim($url, '/');

        return preg_match('~/pcare-rest(?:-v\d+(?:\.\d+)?)?$~i', $base)
            ? $base
            : preg_replace('~^(https://[^/]+)(?:/.*)?$~i', '$1/pcare-rest', $base);
    }

    private function firstProgram(array $participant, array $fields): ?string
    {
        foreach ($fields as $field) {
            $value = $participant[$field] ?? null;
            if (is_scalar($value) && ! in_array(strtolower(trim((string) $value)), ['', '-', 'null'], true)) {
                return mb_substr(trim((string) $value), 0, 50);
            }
        }

        return null;
    }

    public function prepareParticipantCurl(string $type, string $number): ?string
    {
        try {
            $settings = $this->configuration();
        } catch (DecryptException) {
            return null;
        }
        if ($settings === null) {
            return null;
        }

        $path = $type === 'nik' ? 'peserta/nik/' : 'peserta/';
        $quote = static fn (string $value): string => "'".str_replace("'", "'\"'\"'", $value)."'";
        $parts = ['curl --request GET', '--url '.$quote(rtrim($settings['pcare_url'], '/').'/'.$path.rawurlencode($number))];
        foreach ($this->headers($settings, (string) now()->timestamp) as $name => $value) {
            $parts[] = '--header '.$quote($name.': '.$value);
        }

        return implode(' ', $parts);
    }

    private function headers(array $settings, string $timestamp): array
    {
        return [
            'X-cons-id' => $settings['consumer_id'],
            'X-timestamp' => $timestamp,
            'X-signature' => base64_encode(hash_hmac('sha256', $settings['consumer_id'].'&'.$timestamp, $settings['secret_key'], true)),
            'X-authorization' => 'Basic '.base64_encode($settings['username'].':'.$settings['password'].':'.$settings['application_code']),
            'user_key' => $settings['pcare_user_key'],
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    /** @param array{username: string, password: string}|null $doctorCredentials */
    private function configuration(?array $doctorCredentials = null): ?array
    {
        $keys = ['pcare_url', 'consumer_id', 'secret_key', 'username', 'password', 'application_code', 'pcare_user_key'];
        $settings = DB::table('bridging_settings')->whereIn('name', array_diff($keys, array_keys($doctorCredentials ?? [])))
            ->pluck('encrypted_value', 'name')->map(fn (string $value): string => Crypt::decryptString($value))->all() + ($doctorCredentials ?? []);
        foreach ($keys as $key) {
            if (! filled($settings[$key] ?? null)) {
                return null;
            }
        }
        if (! ctype_digit($settings['consumer_id']) || ! ctype_digit($settings['application_code'])
            || str_contains($settings['pcare_url'], '\\')) {
            return null;
        }
        $parts = parse_url($settings['pcare_url']);
        if (($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        return $settings;
    }

    private function decode(mixed $response, array $settings, string $timestamp): array
    {
        $decoded = (new BpjsResponseDecoder)->decode($response, $settings['consumer_id'].$settings['secret_key'].$timestamp);
        if (! is_string($decoded['noKartu'] ?? null) || ! is_string($decoded['nama'] ?? null)) {
            throw new RuntimeException('Invalid participant data.');
        }

        return array_filter(array_intersect_key($decoded, array_flip(['noKartu', 'nama', 'aktif', 'ketAktif', 'tglLahir', 'jnsKelamin'])), is_scalar(...));
    }
}
