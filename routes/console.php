<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Votes are counted incrementally; this repairs any drift from product_votes (the source of truth).
Schedule::command('community:reconcile-votes')->dailyAt('03:30')->onOneServer()->withoutOverlapping();
Schedule::command('community:recalc-ratings')->dailyAt('03:45')->onOneServer()->withoutOverlapping();
Schedule::command('launches:activate')->everyMinute()->onOneServer()->withoutOverlapping();
Schedule::command('launches:finalize-daily')->hourly()->onOneServer()->withoutOverlapping();
// Trending scores are decayed over time, so they are recomputed on a timer (queued; never in a request).
Schedule::job(new \App\Domain\Discovery\Jobs\RecomputeTrending)->everyTenMinutes()->onOneServer();
Schedule::job(new \App\Domain\Analytics\Jobs\AggregateAnalytics)->dailyAt('00:15')->onOneServer();
Schedule::call(fn () => app(\App\Domain\Analytics\Actions\PruneAnalytics::class)->handle())->dailyAt('04:00')->name('analytics:prune')->onOneServer();
Schedule::job(new \App\Domain\Discovery\Jobs\SitemapGenerator)->dailyAt('04:30')->onOneServer();
// Uptime monitoring (plan-gated): queue due checks every minute; keep 90 days of check history.
Schedule::command('uptime:dispatch')->everyMinute()->onOneServer()->withoutOverlapping();
Schedule::command('uptime:dispatch --prune')->dailyAt('04:15')->onOneServer();
// Site Scan reports are kept for site_scan.keep_days (pages go with them).
Schedule::call(fn () => \App\Domain\Tools\Models\SiteScan::query()->where('created_at', '<', now()->subDays((int) config('site_scan.keep_days')))->delete())
    ->dailyAt('04:25')->name('site-scan:prune')->onOneServer();
Schedule::command('seo:dispatch')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
// Social-proof activity older than the longest look-back (30 days) is never shown again.
Schedule::call(fn () => \App\Domain\SocialProof\Models\SocialProofEvent::query()->where('created_at', '<', now()->subDays(31))->delete())
    ->dailyAt('04:20')->name('social-proof:prune')->onOneServer();
// AI blog automation: one heartbeat a minute decides everything from the database (docs/BLOG_AUTOMATION.md).
Schedule::command('blog:tick')->everyMinute()->onOneServer()->withoutOverlapping(5);
Schedule::command('blog:prune')->dailyAt('04:40')->onOneServer();
// Pages waiting to be announced to Bing and Google, first tries and retries alike (docs/SEARCH_ENGINES.md).
Schedule::call(function () {
    if (\App\Domain\Indexing\Models\SearchSubmission::query()->due()->exists()) {
        \App\Domain\Indexing\Jobs\SendSearchSubmissions::dispatch();
    }
})->everyMinute()->name('indexing:send')->onOneServer();
Schedule::call(fn () => \App\Domain\Indexing\Models\SearchSubmission::query()->where('status', '!=', 'pending')->where('created_at', '<', now()->subDays((int) config('indexing.keep_days')))->delete())
    ->dailyAt('04:50')->name('indexing:prune')->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
