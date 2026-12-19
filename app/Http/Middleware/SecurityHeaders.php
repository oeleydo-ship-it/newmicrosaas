<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds baseline HTTP security headers (CSP, X-Content-Type-Options, X-Frame-Options, Referrer-Policy, HSTS).
 */
class SecurityHeaders
{
    /** The Reverb WebSocket origin browsers connect to (dashboard live updates, widget preview). */
    private static function realtimeOrigin(): string
    {
        $rt = \App\Support\Realtime::clientConfig();
        if ($rt === null) {
            return '';
        }
        $ws = ($rt['scheme'] === 'https' ? 'wss' : 'ws').'://'.$rt['host'].':'.$rt['port'];

        return ' '.$ws;
    }

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $isDev = app()->environment('local') && file_exists(public_path('hot'));
        $viteOrigins = $isDev ? ' http://127.0.0.1:5173 http://localhost:5173 ws://127.0.0.1:5173 ws://localhost:5173' : '';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline'".($isDev ? " 'unsafe-eval'{$viteOrigins}" : ''),
            "style-src 'self' 'unsafe-inline'{$viteOrigins}",
            "img-src 'self' data: https:{$viteOrigins}",
            "font-src 'self' data:{$viteOrigins}",
            "connect-src 'self'{$viteOrigins}".self::realtimeOrigin(),
            // Only the video players forum posts may embed (ids are validated server-side).
            "frame-src 'self' ".implode(' ', \App\Domain\Forum\Support\VideoEmbed::FRAME_HOSTS),
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);

        $response->headers->set('Content-Security-Policy', $csp, false);
        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('X-Frame-Options', 'DENY', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()', false);

        if ($request->isSecure() || app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        return $response;
    }
}
