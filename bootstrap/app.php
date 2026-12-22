<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Client IP for rate limiters. TRUSTED_PROXIES empty (default) = X-Forwarded-* is ignored; "*" or a comma-separated
        // list of IPs/CIDRs = those proxies are trusted. See docs/ENV.md before using "*".
        $trusted = trim((string) env('TRUSTED_PROXIES', ''));
        if ($trusted !== '') {
            $middleware->trustProxies(
                at: $trusted === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $trusted)))),
                headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PREFIX,
            );
        }

        $middleware->web(append: [
            \App\Http\Middleware\EnsureInstalled::class,
            // Outside HandleInertiaRequests so it sees the finished page JSON (adds the seo_meta prop).
            \App\Http\Middleware\ResolveSeoMeta::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\CheckMaintenanceMode::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        // Only the single-route POST for one-click unsubscribe (RFC 8058); everything else keeps CSRF.
        $middleware->preventRequestForgery(except: ['newsletter/unsubscribe/*', 'webhooks/stripe', 'sp/*/track']);

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'verified' => \App\Http\Middleware\EnsureEmailVerifiedWhenRequired::class,
            'monetization' => \App\Http\Middleware\EnsureMonetizationEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Path redirects (merged/renamed products): consulted ONLY when a GET request is about to render a 404.
        // Done here (not in a web middleware) because unmatched URLs never reach web middleware.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            $redirect = \App\Domain\Catalog\Models\Redirect::responseFor($request);
            if ($redirect !== null) {
                return $redirect;
            }
            if (! $request->expectsJson() && ! $request->is('api/*') && ! $request->is('webhooks/*') && ! $request->is('badges/*') && ! $request->is('sitemaps/*')) {
                return \Inertia\Inertia::render('Errors/NotFound', [
                    // Unmatched URLs skip the web middleware, so the server renderer needs its route list here.
                    'ziggy' => [...(new \Tighten\Ziggy\Ziggy)->toArray(), 'location' => $request->url()],
                ])->toResponse($request)->setStatusCode(404);
            }

            return null;
        });

        $exceptions->dontFlash(['google_credentials']); // a private key: never kept in the session after a validation error

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
