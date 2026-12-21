<?php

namespace App\Domain\Tools\Jobs;

use App\Domain\Tools\Services\PageRenderer;
use App\Domain\Tools\Services\SeoAnalyzer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * Second look at a JavaScript-built page for the free SEO Checker: audits it again after rendering and puts the result
 * where the visitor's page is polling. Runs on a worker because only workers can reach the browser service.
 */
final class RenderSeoReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const KEY_PREFIX = 'tools:seo:rendered:';

    public const PENDING = 'pending';

    public const UNAVAILABLE = 'unavailable';

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly string $url) {}

    public static function key(string $url): string
    {
        return self::KEY_PREFIX.sha1($url);
    }

    public function handle(SeoAnalyzer $analyzer, PageRenderer $renderer): void
    {
        try {
            $report = $analyzer->analyze($this->url, renderer: $renderer);
        } catch (\Throwable) {
            $report = null;
        }
        if (($report['rendering']['level'] ?? null) !== 'rendered') {
            Cache::put(self::key($this->url), self::UNAVAILABLE, 120);

            return;
        }
        unset($report['internal_links']);
        Cache::put(self::key($this->url), $report + ['checked_at' => now()->toIso8601String()], 600);
    }

    public function failed(?\Throwable $e): void
    {
        Cache::put(self::key($this->url), self::UNAVAILABLE, 120);
    }
}
