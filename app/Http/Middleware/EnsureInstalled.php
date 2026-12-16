<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Redirects first-time visitors to /setup when the database has zero users
 * (fresh installation) so the operator can create the initial Super Admin account.
 * Cached in Redis once installed so it adds zero SQL queries on live traffic.
 */
class EnsureInstalled
{
    public const CACHE_KEY = 'app:installed:v1';

    /** Opt-in toggle for unit tests that explicitly test the first-run redirect. */
    public static bool $enforceInTests = false;

    public function handle(Request $request, Closure $next): Response
    {
        if (app()->runningUnitTests() && ! self::$enforceInTests) {
            return $next($request);
        }

        if (
            $request->is('setup', 'setup/*', 'up', 'media/*', 'webhooks/*', 'robots.txt', 'sitemap.xml', 'sitemaps/*')
            || $request->expectsJson()
        ) {
            return $next($request);
        }

        if (! self::isInstalled()) {
            return redirect()->route('setup.show');
        }

        return $next($request);
    }

    public static function isInstalled(): bool
    {
        try {
            if (! app()->runningUnitTests() && Cache::get(self::CACHE_KEY) === true) {
                return true;
            }

            $exists = User::query()->exists();
            if ($exists && ! app()->runningUnitTests()) {
                Cache::put(self::CACHE_KEY, true, 300);
            }

            return $exists;
        } catch (Throwable) {
            // If DB/migrations are not ready yet, do not trap requests in a redirect loop.
            return true;
        }
    }

    public static function markInstalled(): void
    {
        try {
            Cache::put(self::CACHE_KEY, true, 300);
        } catch (Throwable) {
            // Ignore cache errors.
        }
    }
}
