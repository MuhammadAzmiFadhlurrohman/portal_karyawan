<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForceHttpsMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('testing')) {
            return $next($request);
        }

        $host = strtolower((string) $request->getHost());
        if (
            $host === ''
            || $host === 'localhost'
            || $host === '127.0.0.1'
            || $host === '::1'
            || $host === 'host.docker.internal'
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.test')
            || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false && filter_var($host, FILTER_VALIDATE_IP) !== false
        ) {
            return $next($request);
        }

        $shouldForceHttps = app()->environment('production')
            || str_starts_with((string) config('app.url'), 'https://');

        if (! $shouldForceHttps) {
            return $next($request);
        }

        // Prevent redirect loops behind Cloudflare/reverse proxies
        $cfVisitor = (string) $request->header('CF-Visitor', '');
        $isCfHttps = $cfVisitor !== '' && str_contains($cfVisitor, '"https"');
        $forwardedProto = strtolower((string) $request->header('X-Forwarded-Proto', ''));

        if (! $request->isSecure() && ! $isCfHttps && $forwardedProto !== 'https') {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
