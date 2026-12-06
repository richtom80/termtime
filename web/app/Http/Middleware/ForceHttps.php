<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Production-only: browsers are redirected to HTTPS, API clients are refused (never redirected with a body). */
class ForceHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('termtime.force_https')) {
            return $next($request);
        }

        if (! $request->isSecure()) {
            return $request->is('api/*')
                ? response()->json(['message' => 'HTTPS is required.'], 426)
                : redirect()->secure($request->getRequestUri(), 301);
        }

        $response = $next($request);
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        return $response;
    }
}
