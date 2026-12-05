<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class BpjsRequestLog
{
    public static function send(array &$log, array $headers, ?array $payload = null, int $timeout = 30): Response
    {
        $log['headers'] = $headers;
        $log['payload'] = $payload;
        $pending = Http::withHeaders($headers)->withoutRedirecting()->connectTimeout(5)->timeout($timeout)
            ->beforeSending(function (Request $request) use (&$log): void {
                $log['headers'] = array_map(fn (array $values): string|array => count($values) === 1 ? $values[0] : $values, $request->headers());
            });
        $options = [];
        if ($payload !== null) {
            if (($headers['Content-Type'] ?? null) === 'text/plain') {
                $pending->withBody(json_encode($payload, JSON_THROW_ON_ERROR), 'text/plain');
            } else {
                $options['json'] = $payload;
            }
        }

        try {
            $response = $pending->send($log['method'], $log['url'], $options);
        } catch (ConnectionException $exception) {
            $log['outcome'] = 'connection_error';

            throw $exception;
        }

        $log['http_status'] = $response->status();
        $log['response'] = $response;
        $code = $response->json('metaData.code') ?? $response->json('metadata.code');
        $log['bpjs_code'] = (is_string($code) || is_int($code)) && preg_match('/\A[0-9]{1,3}\z/', (string) $code) && (int) $code > 0
            ? (int) $code : null;

        return $response;
    }

    public static function store(array $log, int $started): void
    {
        try {
            $log['headers'] = BridgingLogDetail::seal((object) ($log['headers'] ?? []));
            $log['payload'] = isset($log['payload']) ? BridgingLogDetail::seal($log['payload']) : null;
            $log['response'] = isset($log['response']) ? BridgingLogDetail::response($log['response']) : null;
            $log['duration_ms'] = (int) ((hrtime(true) - $started) / 1_000_000);
            $log['created_at'] = now();
            DB::table('bridging_logs')->insert($log);
        } catch (Throwable) {
            // A log write must not change the result of a BPJS operation.
        }
    }
}
