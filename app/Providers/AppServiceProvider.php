<?php

namespace App\Providers;

use App\Contracts\AiClient;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Extraction\Exceptions\AiNotConfiguredException;
use App\Domain\Extraction\Screenshot\NullScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotCapturer;
use App\Domain\Extraction\Services\ExtractionConcurrency;
use App\Domain\Identity\Models\Role;
use App\Domain\Submission\Models\Submission;
use App\Infrastructure\FakeAiClient;
use App\Infrastructure\OpenAiClient;
use App\Models\User;
use App\Policies\CategoryPolicy;
use App\Policies\ProductPolicy;
use App\Policies\SubmissionPolicy;
use App\Policies\TagPolicy;
use App\Support\DestructiveDbGuard;
use App\Support\Security\CurlTransport;
use App\Support\Security\DnsResolver;
use App\Support\Security\HttpTransport;
use App\Support\Security\SystemDnsResolver;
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
        $this->app->singleton(ExtractionConcurrency::class);

        // SSRF guard (docs/SECURITY-SSRF.md): SafeFetcher is auto-resolved with these production collaborators.
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);
        $this->app->bind(HttpTransport::class, CurlTransport::class);

        // Extraction (docs/EXTRACTION.md). The AI driver is resolved lazily by the pipeline, inside its error handling,
        // so a misconfiguration becomes a clean `ai_not_configured` failure instead of a crash.
        $this->app->bind(AiClient::class, function ($app) {
            return match (config('ai.driver')) {
                'openai' => $app->make(OpenAiClient::class),
                'fake' => $app->make(FakeAiClient::class),
                default => throw new AiNotConfiguredException('Unknown or missing ai.driver (set AI_DRIVER to openai).'),
            };
        });
        // Part A ships only the null capturer; the Playwright-backed one replaces this binding.
        $this->app->bind(ScreenshotCapturer::class, NullScreenshotCapturer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        DestructiveDbGuard::apply();

        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(Submission::class, SubmissionPolicy::class);

        // Separate buckets per endpoint (a bare throttle:N,M shares one key across routes). Per user, else per IP.
        $key = fn (Request $r) => $r->user()?->getAuthIdentifier() ?? $r->ip();
        RateLimiter::for('search', fn (Request $r) => Limit::perMinute(30)->by($key($r)));
        RateLimiter::for('search-suggest', fn (Request $r) => Limit::perMinute(60)->by($key($r)));
        RateLimiter::for('search-recent', fn (Request $r) => Limit::perMinute(60)->by($key($r)));

        // Submissions: 10/hour per user plus 30/hour per IP as a second layer; guest URL analysis: 3/hour per IP.
        RateLimiter::for('submit', fn (Request $r) => [
            Limit::perHour(10)->by('submit:user:'.($r->user()?->getAuthIdentifier() ?? $r->ip())),
            Limit::perHour(30)->by('submit:ip:'.$r->ip()),
        ]);
        RateLimiter::for('analyze-guest', fn (Request $r) => Limit::perHour(3)->by('analyze:'.$r->ip()));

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
