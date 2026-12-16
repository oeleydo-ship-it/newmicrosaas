<?php

namespace App\Http\Middleware;

use App\Domain\Admin\Services\Settings;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dynamic email verification guard: honors platform_settings `require_email_verification`.
 * When switched OFF in Admin Settings, signed-in users are not blocked by the `verified` middleware.
 */
class EnsureEmailVerifiedWhenRequired
{
    public function handle(Request $request, Closure $next, ?string $redirectToRoute = null): Response
    {
        $required = (bool) app(Settings::class)->get('require_email_verification', true);
        if (! $required) {
            return $next($request);
        }

        return app(EnsureEmailIsVerified::class)->handle($request, $next, $redirectToRoute);
    }
}
