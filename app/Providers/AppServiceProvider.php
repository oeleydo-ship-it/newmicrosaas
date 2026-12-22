<?php

namespace App\Providers;

use App\Contracts\AiClient;
use App\Contracts\AiSearchTranslator;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Extraction\Exceptions\AiNotConfiguredException;
use App\Domain\Extraction\Screenshot\HttpScreenshotCapturer;
use App\Domain\Extraction\Screenshot\NullScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotCapturer;
use App\Domain\Extraction\Screenshot\ScreenshotServiceTransport;
use App\Domain\Extraction\Services\ImageOptimizer;
use App\Domain\Extraction\Services\OptimizeImages;
use App\Infrastructure\CurlScreenshotServiceTransport;
use App\Domain\Extraction\Services\ExtractionConcurrency;
use App\Domain\Identity\Models\Role;
use App\Domain\Submission\Models\Submission;
use App\Infrastructure\FakeAiClient;
use App\Infrastructure\OpenAiClient;
use App\Infrastructure\FakeAiSearchTranslator;
use App\Infrastructure\OpenAiSearchTranslator;
use App\Models\User;
use App\Policies\CategoryPolicy;
use App\Policies\ProductPolicy;
use App\Policies\SubmissionPolicy;
use App\Policies\TagPolicy;
use App\Support\DestructiveDbGuard;
use App\Support\Security\CurlTransport;
use App\Support\Security\DnsResolver;
use App\Support\Security\HttpTransport;
use App\Support\Security\SafeFetcher;
use App\Support\Security\SystemDnsResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ExtractionConcurrency::class);

        // Per-request/per-job memo of billing plans (PlanCatalog): scoped, so queue workers re-read after admin edits.
        $this->app->scoped('billing.plans.memo', fn () => new \ArrayObject());

        // SSRF guard (docs/SECURITY-SSRF.md): SafeFetcher is auto-resolved with these production collaborators.
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);
        $this->app->bind(\App\Domain\Owner\Services\DnsTxtResolver::class, \App\Domain\Owner\Services\SystemDnsTxtResolver::class);
        $this->app->bind(HttpTransport::class, CurlTransport::class);

        // Extraction (docs/EXTRACTION.md). The AI driver is resolved lazily by the pipeline, inside its error handling,
        // so a misconfiguration becomes a clean `ai_not_configured` failure instead of a crash.
        $this->app->bind(AiSearchTranslator::class, fn ($app) => match (config('ai.driver')) { 'openai' => $app->make(OpenAiSearchTranslator::class), 'fake' => $app->make(FakeAiSearchTranslator::class), default => throw new AiNotConfiguredException('Unknown or missing ai.driver (set AI_DRIVER to openai).') });
        $this->app->bind(AiClient::class, function ($app) {
            return match (config('ai.driver')) {
                'openai' => $app->make(OpenAiClient::class),
                'none' => $app->make(\App\Infrastructure\MetadataOnlyAiClient::class),
                'fake' => $app->make(FakeAiClient::class),
                default => throw new AiNotConfiguredException('Unknown or missing ai.driver (set AI_DRIVER to openai).'),
            };
        });
        // Screenshots (docs/SCREENSHOTS.md): screenshots.driver=http talks to the internal Playwright service; anything else
        // (testing, no service URL configured) means "no screenshot". The service URL is operator config, never user input.
        $this->app->bind(ScreenshotServiceTransport::class, fn () => new CurlScreenshotServiceTransport((string) config('screenshots.service_url')));
        $this->app->bind(ScreenshotCapturer::class, function ($app) {
            $primary = null;
            if (config('screenshots.driver') === 'http' && config('screenshots.service_url') && config('screenshots.token')) {
                $primary = new HttpScreenshotCapturer(
                    $app->make(ScreenshotServiceTransport::class),
                    $app->make(DnsResolver::class),
                    token: (string) config('screenshots.token'),
                    timeoutSeconds: (int) config('screenshots.timeout'),
                );
            }

            if (config('screenshots.public_fallback') && ! app()->runningUnitTests()) {
                return new \App\Domain\Extraction\Screenshot\PublicFallbackScreenshotCapturer(
                    $primary,
                    $app->make(DnsResolver::class),
                    timeoutSeconds: (int) config('screenshots.timeout', 20),
                );
            }

            return $primary ?? $app->make(NullScreenshotCapturer::class);
        });
        $this->app->bind(OptimizeImages::class, fn ($app) => new OptimizeImages(
            $app->make(ImageOptimizer::class),
            $app->make(SafeFetcher::class),
            budgetSeconds: (float) config('screenshots.assets_budget_seconds'),
            maxCandidates: (int) config('screenshots.max_candidates'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        $this->bustSitemapOnContentChanges();
        // New, changed and removed pages are announced to search engines (docs/SEARCH_ENGINES.md).
        foreach (\App\Domain\Indexing\Services\PublicPage::TYPES as $model) {
            // Not observe(): that boots the model right here and so changes the order of its own listeners.
            foreach (['saving', 'created', 'updated', 'deleted'] as $event) {
                $model::$event([\App\Domain\Indexing\Observers\AnnounceContent::class, $event]);
            }
        }
        \App\Domain\Catalog\Models\ProductFeature::observe(\App\Domain\Indexing\Observers\AnnounceProductFeatures::class);

        // Password policy for registration, resets, changes and admin-created users: 8+ chars with letters and
        // numbers; in production also refused if it appears in a known breach corpus (k-anonymity API).
        Password::defaults(function () {
            $rule = Password::min(8)->max(255)->letters()->numbers();

            return $this->app->environment('production') ? $rule->uncompromised() : $rule;
        });

        // The e2e fetch allow-list must never survive outside local/testing with debug on (docs/SECURITY-SSRF.md).
        if ((array) config('security.fetch_allow_hosts', []) !== [] && ! \App\Support\Security\FetchAllowList::active()) {
            \Illuminate\Support\Facades\Log::critical('E2E_ALLOW_HOSTS is set outside the local/testing environment with debug on; ignoring it. Remove it from this environment.', [
                'env' => app()->environment(),
            ]);
            config(['security.fetch_allow_hosts' => []]);
        }

        DestructiveDbGuard::apply();
        app(\App\Domain\Admin\Services\RuntimeConfig::class)->apply();

        \App\Domain\Community\Services\MergeProductVotes::register();
        \App\Domain\Community\Services\MergeProductReviews::register();
        \App\Domain\Community\Services\MergeProductBookmarks::register();

        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(Submission::class, SubmissionPolicy::class);
        Gate::policy(\App\Domain\Community\Models\Review::class, \App\Domain\Community\Policies\ReviewPolicy::class);
        Gate::policy(\App\Domain\Launch\Models\Launch::class, \App\Domain\Launch\Policies\LaunchPolicy::class);
        Gate::policy(\App\Domain\Discovery\Models\ProductCollection::class, \App\Domain\Discovery\Policies\CollectionPolicy::class);

        // Separate buckets per endpoint (a bare throttle:N,M shares one key across routes). Per user, else per IP.
        $key = fn (Request $r) => $r->user()?->getAuthIdentifier() ?? $r->ip();
        // Votes: 60/min per user (well above the abuse-flag threshold in config/community.php) and a generous per-IP
        // ceiling so a shared office/campus IP is not throttled by its members' normal use.
        RateLimiter::for('vote', fn (Request $r) => [
            Limit::perMinute(60)->by('vote:user:'.($r->user()?->getAuthIdentifier() ?? $r->ip())),
            Limit::perMinute(600)->by('vote:ip:'.$r->ip()),
        ]);
        // Reviews: creating is rare (10/hour per user, 30/hour per IP); edits, helpful votes, reports and responses 60/min.
        RateLimiter::for('review-create', fn (Request $r) => [
            Limit::perHour(10)->by('review-create:user:'.($r->user()?->getAuthIdentifier() ?? $r->ip())),
            Limit::perHour(30)->by('review-create:ip:'.$r->ip()),
        ]);
        RateLimiter::for('review', fn (Request $r) => Limit::perMinute(60)->by('review:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        // Bookmarks: cheap, idempotent writes; 60/min per user. Dashboard writes (settings, notification reads) 30/min.
        RateLimiter::for('bookmark', fn (Request $r) => Limit::perMinute(60)->by('bookmark:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('dashboard-write', fn (Request $r) => Limit::perMinute(30)->by('dashboard-write:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('launch-write', fn (Request $r) => Limit::perMinute(20)->by('launch-write:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('search', fn (Request $r) => Limit::perMinute(30)->by($key($r)));
        RateLimiter::for('ai-search', fn (Request $r) => Limit::perMinute(10)->by('ai-search:'.$key($r)));
        RateLimiter::for('search-suggest', fn (Request $r) => Limit::perMinute(60)->by($key($r)));
        RateLimiter::for('search-recent', fn (Request $r) => Limit::perMinute(60)->by($key($r)));

        // Authentication endpoints (per IP; LoginRequest adds a per-account lockout on top).
        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(20)->by('login:'.$r->ip()));
        RateLimiter::for('register', fn (Request $r) => [
            Limit::perMinute(5)->by('register:min:'.$r->ip()),
            Limit::perHour(20)->by('register:hour:'.$r->ip()),
        ]);
        RateLimiter::for('password-reset', fn (Request $r) => [
            Limit::perMinute(5)->by('pw-reset:ip:'.$r->ip()),
            Limit::perHour(10)->by('pw-reset:email:'.mb_strtolower((string) $r->input('email'))),
        ]);
        // Widget script: served from many visitors' browsers on makers' sites; cached, so a generous per-IP ceiling.
        RateLimiter::for('widget', fn (Request $r) => Limit::perMinute(300)->by('widget:'.$r->ip()));
        // Social-proof beacons: a few per page view; also caps how fast one IP can inflate a widget's numbers.
        RateLimiter::for('social-proof-track', fn (Request $r) => Limit::perMinute(60)->by('sp-track:'.$r->ip()));
        // Owners running SEO audits by hand (plan limits per day are enforced separately).
        RateLimiter::for('seo-audit', fn (Request $r) => Limit::perMinute(5)->by('seo-audit:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('oauth', fn (Request $r) => Limit::perMinute(20)->by('oauth:'.$r->ip()));
        // Public Uptime/SEO checkers make outbound requests: keep each IP to a human pace.
        RateLimiter::for('site-tools', fn (Request $r) => [
            Limit::perMinute(10)->by('site-tools:min:'.$r->ip()),
            Limit::perDay(200)->by('site-tools:day:'.$r->ip()),
        ]);

        // Newsletter sponsorship inquiries: a handful per IP; a real brand needs one.
        RateLimiter::for('sponsor-inquiry', fn (Request $r) => [
            Limit::perMinute(3)->by('sponsor-inquiry:min:'.$r->ip()),
            Limit::perDay(10)->by('sponsor-inquiry:day:'.$r->ip()),
        ]);

        // Submissions: 10/hour per user plus 30/hour per IP as a second layer; guest URL analysis: 3/hour per IP.
        RateLimiter::for('submit', fn (Request $r) => [
            Limit::perHour(10)->by('submit:user:'.($r->user()?->getAuthIdentifier() ?? $r->ip())),
            Limit::perHour(30)->by('submit:ip:'.$r->ip()),
        ]);
        // Progress polling is every 2s (30/min); 60/min leaves room for two tabs and backoff retries.
        RateLimiter::for('submission-status', fn (Request $r) => Limit::perMinute(60)->by('submission-status:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('submission-retry', fn (Request $r) => Limit::perHour(10)->by('submission-retry:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('submission-write', fn (Request $r) => Limit::perMinute(30)->by('submission-write:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('submission-upload', fn (Request $r) => Limit::perHour(30)->by('submission-upload:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('submission-review', fn (Request $r) => Limit::perMinute(30)->by('submission-review:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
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

    /**
     * The sitemap is cached on disk for up to 6 hours; changes to anything it lists mark it stale so the next
     * /sitemap.xml request rebuilds it. Only attributes that change a URL or whether it is indexable count.
     */
    private function bustSitemapOnContentChanges(): void
    {
        $watched = [
            \App\Domain\Forum\Models\ForumPost::class => ['slug', 'title', 'body', 'hidden_at', 'is_locked', 'topic_id', 'comments_count'],
            \App\Domain\Forum\Models\ForumTopic::class => ['slug'],
            Product::class => ['slug', 'status'],
            Category::class => ['slug'],
            \App\Domain\Content\Models\BlogPost::class => ['slug', 'status', 'noindex', 'published_at'],
            \App\Domain\Content\Models\Page::class => ['slug', 'status', 'noindex', 'published_at'],
        ];

        foreach ($watched as $model => $attributes) {
            $model::saved(function ($record) use ($attributes) {
                if ($record->wasRecentlyCreated || $record->wasChanged($attributes)) {
                    \App\Domain\Discovery\Jobs\SitemapGenerator::markStale();
                }
            });
            $model::deleted(fn () => \App\Domain\Discovery\Jobs\SitemapGenerator::markStale());
        }
    }
}
