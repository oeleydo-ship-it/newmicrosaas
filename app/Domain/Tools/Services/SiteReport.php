<?php

namespace App\Domain\Tools\Services;

use App\Domain\Tools\Models\SiteScan;
use App\Domain\Tools\Models\SiteScanPage;
use App\Domain\Tools\Support\SiteUrl;
use Illuminate\Support\Collection;

/**
 * Turns the audited pages of a scan into site-wide findings and one score: the average page score minus a small
 * penalty per site-wide problem (at most 20 points). Findings only claim what the scanned pages show.
 */
class SiteReport
{
    private const MAX_LISTED = 25;

    private const MAX_PENALTY = 20;

    /** @return array{score: ?int, issues: list<array{id: string, severity: string, title: string, detail: string, items: list<array{label: string, urls: list<string>}>}>} */
    public function build(SiteScan $scan): array
    {
        /** @var Collection<int, SiteScanPage> $pages */
        $pages = $scan->pages()->orderBy('id')->get();
        $done = $pages->where('status', SiteScanPage::DONE)->values();
        if ($done->isEmpty()) {
            return ['score' => null, 'issues' => []];
        }

        $meta = $scan->meta ?? [];
        $issues = [];
        $penalty = 0;
        $add = function (string $id, string $severity, string $title, string $detail, array $items = [], int $cost = 0) use (&$issues, &$penalty): void {
            $issues[] = ['id' => $id, 'severity' => $severity, 'title' => $title, 'detail' => $detail, 'items' => array_slice($items, 0, self::MAX_LISTED)];
            $penalty += $cost;
        };

        // Who links to whom, among the scanned pages.
        $linkedFrom = [];
        foreach ($done as $page) {
            foreach ($page->links ?? [] as $url) {
                if ($url !== $page->url) {
                    $linkedFrom[$url][] = $page->url;
                }
            }
        }

        $broken = $pages->where('status', SiteScanPage::ERROR);
        if ($broken->isNotEmpty()) {
            $n = $broken->count();
            $add('broken', 'fail', $n === 1 ? '1 page did not load' : "{$n} pages did not load",
                'Visitors and crawlers hit an error on these addresses. Fix the page, or update the links and sitemap entries that lead to it.',
                $broken->map(fn (SiteScanPage $p) => [
                    'label' => $p->url.' ('.($p->status_code ? "HTTP {$p->status_code}" : 'no answer').')',
                    'urls' => array_slice($linkedFrom[$p->url] ?? [], 0, 5),
                ])->values()->all(), min(10, 3 * $n));
        }

        foreach (['title' => ['Duplicate titles', 3], 'description' => ['Duplicate meta descriptions', 2]] as $field => [$label, $cost]) {
            $groups = $done->filter(fn (SiteScanPage $p) => filled($p->report['summary'][$field] ?? null) && $this->isIndexTarget($p))
                ->groupBy(fn (SiteScanPage $p) => mb_strtolower($p->report['summary'][$field]))->filter(fn ($g) => $g->count() > 1);
            if ($groups->isNotEmpty()) {
                $add("duplicate_{$field}", 'warn', $label, 'Search engines cannot tell these pages apart. Give each page its own.',
                    $groups->map(fn ($g) => ['label' => $g->first()->report['summary'][$field], 'urls' => $g->pluck('url')->take(10)->all()])->values()->all(), $cost);
            }
        }

        $hidden = $done->filter(fn (SiteScanPage $p) => $p->in_sitemap && ($p->report['summary']['noindex'] ?? false));
        if ($hidden->isNotEmpty()) {
            $add('noindex_in_sitemap', 'warn', 'Sitemap lists pages marked noindex',
                'The sitemap asks search engines to index these pages while the pages say not to. Remove one of the two signals.',
                $this->urlItems($hidden->pluck('url')), 2);
        }

        $start = $meta['start_url'] ?? $scan->url;
        $orphans = $done->filter(fn (SiteScanPage $p) => $p->url !== $start && ! isset($linkedFrom[$p->url]));
        if ($orphans->isNotEmpty()) {
            $add('orphans', 'warn', 'Pages no scanned page links to',
                'These came from the sitemap. Pages without internal links are harder to find and tend to rank worse. A page we did not scan may still link to them.',
                $this->urlItems($orphans->pluck('url')), 1);
        }

        $moved = $done->filter(fn (SiteScanPage $p) => ($p->report['redirects'] ?? 0) > 0 && $p->source !== 'start');
        if ($moved->isNotEmpty()) {
            $add('redirecting', 'warn', 'Links that redirect', 'Link straight to the final address to save visitors and crawlers a step.',
                $moved->map(fn (SiteScanPage $p) => ['label' => $p->url.' → '.($p->report['url'] ?? ''), 'urls' => array_slice($linkedFrom[$p->url] ?? [], 0, 5)])->values()->all(), 1);
        }

        if (! ($meta['sitemap_found'] ?? false)) {
            $add('no_sitemap', 'warn', 'No XML sitemap', 'We found none at /sitemap.xml or in robots.txt. A sitemap helps search engines find every page.', [], 2);
        }
        if (! ($meta['has_robots'] ?? false)) {
            $add('no_robots', 'warn', 'No robots.txt', 'It tells crawlers what to index and where your sitemap is.', [], 1);
        }
        if (($meta['blocked'] ?? 0) > 0) {
            $add('blocked', 'info', 'Links blocked by robots.txt', 'We skipped links your robots.txt closes to crawlers. Check that nothing important is among them.');
        }

        // The page checks that fail most often: fixing one template usually fixes them everywhere.
        $common = [];
        foreach ($done as $page) {
            foreach ($page->report['checks'] ?? [] as $check) {
                if ($check['status'] !== 'pass') {
                    $common[$check['id']]['label'] = $check['label'];
                    $common[$check['id']]['fail'] = ($common[$check['id']]['fail'] ?? false) || $check['status'] === 'fail';
                    $common[$check['id']]['urls'][] = $page->url;
                }
            }
        }
        $common = collect($common)->filter(fn ($c) => count($c['urls']) > 1)->sortByDesc(fn ($c) => ($c['fail'] ? 1000 : 0) + count($c['urls']));
        if ($common->isNotEmpty()) {
            $add('common', $common->contains('fail', true) ? 'fail' : 'warn', 'Problems shared by several pages',
                'These usually come from one template, so a single fix can clear them everywhere.',
                $common->map(fn ($c) => ['label' => $c['label'].': '.count($c['urls']).' of '.$done->count().' pages', 'urls' => array_slice($c['urls'], 0, 10)])->values()->all());
        }

        $average = (float) $done->avg('score');

        return ['score' => (int) max(0, round($average - min(self::MAX_PENALTY, $penalty))), 'issues' => $issues];
    }

    /** False for pages search engines leave out anyway: noindex, or a canonical link to another address. */
    private function isIndexTarget(SiteScanPage $page): bool
    {
        $summary = $page->report['summary'] ?? [];
        $canonical = isset($summary['canonical']) ? SiteUrl::resolve($summary['canonical'], $page->url) : null;

        return ! ($summary['noindex'] ?? false) && ($canonical === null || SiteUrl::sameAddress($canonical, $page->report['url'] ?? $page->url));
    }

    /** @return list<array{label: string, urls: list<string>}> */
    private function urlItems(Collection $urls): array
    {
        return $urls->map(fn (string $u) => ['label' => $u, 'urls' => []])->values()->all();
    }
}
