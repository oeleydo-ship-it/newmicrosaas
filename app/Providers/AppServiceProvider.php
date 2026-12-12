<?php

namespace App\Providers;

use App\Domain\Identity\Models\Role;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Separate buckets per endpoint (a bare throttle:N,M shares one key across routes). Per user, else per IP.
        $key = fn (Request $r) => $r->user()?->getAuthIdentifier() ?? $r->ip();
        RateLimiter::for('search', fn (Request $r) => Limit::perMinute(30)->by($key($r)));
        RateLimiter::for('search-suggest', fn (Request $r) => Limit::perMinute(60)->by($key($r)));
        RateLimiter::for('search-recent', fn (Request $r) => Limit::perMinute(60)->by($key($r)));

        // Super Admin passes every gate; other users are authorised by the
        // permissions attached to their roles. Returning null defers to policies.
        Gate::before(function (User $user, string $ability) {
            if ($user->hasRole(Role::SUPER_ADMIN)) {
                return true;
            }

            return $user->hasPermission($ability) ?: null;
        });
    }
}
