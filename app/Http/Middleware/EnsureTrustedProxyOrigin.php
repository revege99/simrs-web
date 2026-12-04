<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTrustedProxyOrigin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('trustedproxy.origin');
        if ($expected !== null && $request->isFromTrustedProxy() && $request->getSchemeAndHttpHost() !== $expected) {
            return new Response('Invalid forwarded origin.', 400, ['Cache-Control' => 'no-store']);
        }

        return $next($request);
    }
}
