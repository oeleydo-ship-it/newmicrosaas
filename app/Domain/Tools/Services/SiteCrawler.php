<?php

namespace App\Domain\Tools\Services;

use App\Domain\Tools\Models\SiteScan;
use App\Domain\Tools\Models\SiteScanPage;
use App\Domain\Tools\Support\RobotsTxt;
use App\Domain\Tools\Support\SiteUrl;
use App\Support\Security\FetchFailedException;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;

/**
 * Works through a site scan in small steps so it can stop and resume: begin() reads robots.txt and the sitemap and
 * queues the first pages, next() audits one page and queues the links it found, finish() writes the site report.
 * Same host only, robots.txt respected, every request through SafeFetcher.
 */
class SiteCrawler
{
    private const SKIP_EXTENSIONS = '/\.(?:pdf|jpe?g|png|gif|webp|avif|svg|ico|css|js|mjs|json|xml|rss|atom|txt|csv|zip|gz|rar|7z|dmg|exe|msi|apk|mp3|mp4|webm|mov|avi|woff2?|ttf|eot|docx?|xlsx?|pptx?)$/i';

    /** Never followed: opening these could sign someone out, change a cart, or loop through endless calendars. */
    private const SKIP_PATHS = '#/(?:logout|log-out|signout|sign-out|wp-admin|wp-login\.php|cart|checkout|cdn-cgi)(?:/|$)#i';

    private const MAX_SITEMAPS = 4;

    private const MAX_SITEMAP_URLS = 500;

    public function __construct(
        private readonly SafeFetcher $fetcher,
        private readonly SeoAnalyzer $analyzer,
        private readonly PageRenderer $renderer,
        private readonly SiteReport $report,
        private readonly UrlNormalizer $normalizer = new UrlNormalizer,
    ) {}

    /** @return bool false when the site cannot be scanned (the scan is then marked failed) */
    public function begin(SiteScan $scan): bool
    {
        $scan->update(['status' => SiteScan::RUNNING, 'started_at' => now()]);

        try {
            // Find out where the address really lives (http -> https, bare domain -> www) before queueing anything.
            [$home] = $this->analyzer->fetchPage($scan->url);
        } catch (UnsafeUrlException|FetchFailedException $e) {
            return $this->fail($scan, $e->publicMessage());
        }

        $start = $this->normalize($home->finalUrl) ?? $home->finalUrl;
        $files = $this->analyzer->siteFiles($start);
        $robots = new RobotsTxt((string) $files['robots']);
        if (! $robots->allows(SiteUrl::pathAndQuery($start), $this->agent())) {
            return $this->fail($scan, 'This site\'s robots.txt asks crawlers like ours not to scan it.');
        }

        $sitemapUrls = $this->sitemapUrls($robots->sitemaps() ?: [$files['sitemap_url']], $start);
        $scan->update([
            'host' => mb_substr(strtolower((string) parse_url($start, PHP_URL_HOST)), 0, 255),
            'meta' => [
                'start_url' => $start,
                'robots' => mb_scrub(mb_strcut(str_replace("\0", '', (string) $files['robots']), 0, 64 * 1024)),
                'has_robots' => $files['robots'] !== null,
                'sitemap_url' => $files['sitemap_url'],
                'sitemap_found' => $files['sitemap_found'],
                'sitemap_count' => count($sitemapUrls),
                'blocked' => 0,
                'found' => 0,
                'rendered' => 0,
                'browser' => $this->renderer->enabled(),
            ],
        ]);

        $this->enqueue($scan, [$start], 'start', $sitemapUrls);
        // Half the places go to the sitemap; the rest is left for links, so both kinds of page are covered.
        $this->enqueue($scan, array_slice($sitemapUrls, 0, max(1, intdiv($this->maxPages(), 2))), 'sitemap', $sitemapUrls);

        return true;
    }

    /** Audit the next waiting page. @return bool false when none is left */
    public function next(SiteScan $scan): bool
    {
        $page = $scan->pages()->where('status', SiteScanPage::PENDING)->orderBy('id')->first();
        if ($page === null) {
            // Links did not fill the limit: use what is left of the sitemap.
            return $this->topUpFromSitemap($scan) && $this->next($scan);
        }

        try {
            [$fetched, $ms] = $this->analyzer->fetchPage($page->url);
            if (! SiteUrl::sameSite($fetched->finalUrl, $page->url)) {
                $page->update(['status' => SiteScanPage::SKIPPED, 'error' => 'Redirects to another website.']);
                $scan->touch();

                return true;
            }

            $html = null;
            $meta = $scan->meta;
            if ($meta['browser'] && $meta['rendered'] < (int) config('site_scan.max_rendered_pages') && $this->analyzer->looksClientRendered($fetched->body)) {
                $html = $this->renderer->render($fetched->finalUrl);
                $meta['rendered']++;
                $scan->update(['meta' => $meta]);
            }

            $report = $this->analyzer->inspect($fetched, $ms, $html);
            $links = array_values(array_unique(array_filter(array_map(fn ($u) => $this->normalize($u, $page->url), $report['internal_links']))));
            unset($report['internal_links']);
            $report['redirects'] = count($fetched->redirects);

            $page->update([
                'status' => SiteScanPage::DONE,
                'status_code' => $fetched->status,
                'score' => $report['score'],
                'rendered' => $html !== null,
                'report' => $report,
                'links' => $links,
            ]);
            $this->enqueue($scan, $links, 'link');
        } catch (FetchFailedException $e) {
            $page->update(['status' => SiteScanPage::ERROR, 'status_code' => $e->status, 'error' => $e->status !== null
                ? "The server answered with HTTP {$e->status}."
                : $e->publicMessage()]);
        } catch (UnsafeUrlException $e) {
            $page->update(['status' => SiteScanPage::SKIPPED, 'error' => match ($e->reason) {
                'bad_content_type' => 'Not an HTML page.',
                'body_too_large' => 'The page is larger than 2 MB.',
                default => $e->publicMessage(),
            }]);
        }
        $scan->touch();

        return true;
    }

    public function finish(SiteScan $scan): void
    {
        $result = $this->report->build($scan);
        if ($result['score'] === null) {
            $this->fail($scan, "We couldn't read any page of this site.");

            return;
        }
        $scan->update(['status' => SiteScan::DONE, 'score' => $result['score'], 'issues' => $result['issues'], 'finished_at' => now()]);
    }

    public function fail(SiteScan $scan, string $message): bool
    {
        $scan->update(['status' => SiteScan::FAILED, 'error' => mb_substr($message, 0, 250), 'finished_at' => now()]);

        return false;
    }

    /**
     * @param  list<string>  $urls  normalized
     * @param  list<string>|null  $sitemapUrls
     */
    private function enqueue(SiteScan $scan, array $urls, string $source, ?array $sitemapUrls = null): void
    {
        $meta = $scan->meta;
        $robots = new RobotsTxt((string) ($meta['robots'] ?? ''));
        $existing = $scan->pages()->pluck('url_hash')->flip();
        $room = $this->maxPages() - $existing->count();
        $inSitemap = array_flip($sitemapUrls ?? []);
        $rows = [];
        $blocked = 0;

        foreach ($urls as $url) {
            $hash = sha1($url);
            if (isset($existing[$hash]) || isset($rows[$hash]) || $this->isSkippable($url)) {
                continue;
            }
            if (! $robots->allows(SiteUrl::pathAndQuery($url), $this->agent())) {
                $blocked++;

                continue;
            }
            if (count($rows) >= $room) {
                break;
            }
            $rows[$hash] = [
                'site_scan_id' => $scan->id, 'url' => $url, 'url_hash' => $hash, 'source' => $source,
                'status' => SiteScanPage::PENDING, 'in_sitemap' => $source === 'sitemap' || isset($inSitemap[$url]),
                'created_at' => now(), 'updated_at' => now(),
            ];
        }

        if ($rows !== []) {
            SiteScanPage::query()->insertOrIgnore(array_values($rows));
        }
        if ($blocked > 0) {
            $scan->update(['meta' => ['blocked' => max($meta['blocked'], $blocked)] + $meta]);
        }
    }

    private function topUpFromSitemap(SiteScan $scan): bool
    {
        $before = $scan->pages()->count();
        $meta = $scan->meta;
        if ($before >= $this->maxPages() || ($meta['topped_up'] ?? false) || ! $meta['sitemap_found']) {
            return false;
        }
        $scan->update(['meta' => ['topped_up' => true] + $meta]);
        $urls = $this->sitemapUrls((new RobotsTxt($meta['robots']))->sitemaps() ?: [$meta['sitemap_url']], $meta['start_url']);
        $this->enqueue($scan, $urls, 'sitemap', $urls);

        return $scan->pages()->count() > $before;
    }

    /**
     * Page URLs of this site from its sitemaps (one level of sitemap index is followed).
     *
     * @param  list<string>  $sitemaps
     * @return list<string> normalized
     */
    private function sitemapUrls(array $sitemaps, string $base): array
    {
        $queue = array_slice($sitemaps, 0, self::MAX_SITEMAPS);
        $urls = [];
        for ($i = 0; $i < count($queue) && $i < self::MAX_SITEMAPS; $i++) {
            if (! SiteUrl::sameSite($queue[$i], $base)) {
                continue;
            }
            try {
                $xml = $this->fetcher->withLimits(['application/xml', 'text/xml'], 2 * 1024 * 1024, 5)->get($queue[$i])->body;
            } catch (UnsafeUrlException|FetchFailedException) {
                continue;
            }
            // <loc> values only, read as text: no XML parser, so no entities or external references.
            preg_match_all('#<loc>\s*(?:<!\[CDATA\[)?\s*([^<\s\]]+)#i', $xml, $m);
            $isIndex = stripos($xml, '<sitemapindex') !== false;
            foreach ($m[1] as $loc) {
                $loc = html_entity_decode($loc, ENT_QUOTES | ENT_XML1, 'UTF-8');
                if ($isIndex) {
                    $queue[] = $loc;
                } elseif (count($urls) < self::MAX_SITEMAP_URLS && SiteUrl::sameSite($loc, $base) && ($n = $this->normalize($loc, $base)) !== null) {
                    $urls[$n] = true;
                }
            }
        }

        return array_map('strval', array_keys($urls));
    }

    /** Canonical form used to compare pages; when $base is given, its scheme and host are used (www or not). */
    private function normalize(string $url, ?string $base = null): ?string
    {
        if ($base !== null) {
            $url = SiteUrl::origin($base).SiteUrl::pathAndQuery($url);
        }
        try {
            return $this->normalizer->normalize($url)->canonical;
        } catch (UnsafeUrlException) {
            return null;
        }
    }

    private function isSkippable(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return preg_match(self::SKIP_EXTENSIONS, $path) === 1 || preg_match(self::SKIP_PATHS, $path) === 1;
    }

    private function maxPages(): int
    {
        return max(1, (int) config('site_scan.max_pages'));
    }

    /** The product token of SafeFetcher's User-Agent. */
    private function agent(): string
    {
        return config('app.name').'Bot';
    }
}
