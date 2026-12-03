<?php

namespace App\Http\Middleware;

use App\Support\DevDebugger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class DevDebugRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! DevDebugger::enabled()
            || ($request->header('X-Simrs-Debug') !== '1' && $request->query('_simrs_debug') !== '1')
            || ! $request->user()?->khanza_admin
            || ! $request->user()->hasVerifiedEmail()) {
            return $next($request);
        }

        $debugger = app(DevDebugger::class);
        $debugger->startRequest();
        $route = $request->route();
        $debugger->route($request->method(), $route?->uri() ?? '[route tidak ditemukan]', $route?->getName());
        $start = hrtime(true);
        $status = null;

        try {
            $response = $next($request);
            $status = $response->getStatusCode();
            if (config('dev-debug.request')) {
                $hasErrors = $debugger->hasErrors();
                $debugger->write(match (true) {
                    $status >= 500 => 'ERROR',
                    $hasErrors => 'ERROR',
                    $status >= 400 => 'WARNING',
                    default => 'SUCCESS',
                }, 'HTTP '.$status.($status < 400 && $hasErrors ? ' dikembalikan, tetapi ada error backend. Lihat rincian di atas.' : ''), ['status' => $status]);
            }

            if (config('dev-debug.performance')) {
                $debugger->write('PERFORMANCE', 'Durasi request', [
                    'duration_ms' => round((hrtime(true) - $start) / 1_000_000, 2), 'status' => $status,
                ]);
            }
            $response->headers->set('Cache-Control', 'private, no-store');
            $encoded = $debugger->encode();
            $response->headers->set('Server-Timing', 'simrs-debug;desc="'.$encoded.'"', false);
            $content = $response->getContent();
            if (is_string($content) && str_contains($content, '<meta name="simrs-debug-response" content="">')) {
                $response->setContent(str_replace(
                    '<meta name="simrs-debug-response" content="">',
                    '<meta name="simrs-debug-response" content="'.$encoded.'">',
                    $content,
                ));
                $response->headers->remove('Content-Length');
            }

            return $response;
        } catch (Throwable $error) {
            $debugger->exception($error);

            throw $error;
        } finally {
            $debugger->finishRequest();
        }
    }
}
