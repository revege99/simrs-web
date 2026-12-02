<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class ResolveDemoLogin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('login.store')) {
            return $next($request);
        }

        $field = Fortify::username();
        $identifier = strtolower(trim($request->string($field)->toString()));
        $demoEmail = config('simrs.demo_login_email');

        if (app()->isLocal() && $identifier === 'admin') {
            $request->merge([$field => $demoEmail]);
        } elseif (! app()->isLocal() && $identifier === $demoEmail) {
            throw ValidationException::withMessages([$field => trans('auth.failed')]);
        }

        return $next($request);
    }
}
