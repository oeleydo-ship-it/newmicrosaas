<?php

namespace App\Support\Seo;

use App\Domain\Admin\Services\Settings;
use Illuminate\Http\Request;

/**
 * Turns a page's `seo` prop into the final head tags: title, description, canonical, robots, OpenGraph,
 * Twitter Card and JSON-LD.
 *
 * It is the single source for both renderings: the root Blade view prints the result into the server HTML
 * (what crawlers read without running JavaScript), and the same array reaches the client as the `seo_meta`
 * prop (ResolveSeoMeta middleware) so <SeoHead> keeps the tags in step during Inertia navigation.
 *
 * Accepted `seo` keys, all optional: title, description, canonical, noindex, robots, type, image, og_image,
 * og {title, description, url, type, image}, json_ld (one schema or a list), breadcrumbs (list of
 * {name, url}; becomes a BreadcrumbList). A top-level `structured_data` prop is also emitted as JSON-LD.
 */
final class SeoMeta
{
    /** Query keys that never belong in a canonical URL: campaign tracking, referrers, click ids and sort orders. */
    public const STRIPPED_PARAMS = [
        'ref', 'ref_src', 'referrer', 'sort', 'comments', 'fbclid', 'gclid', 'gbraid', 'wbraid', 'dclid',
        'msclkid', 'yclid', 'twclid', 'li_fat_id', 'igshid', 'mc_cid', 'mc_eid', '_ga', '_gl',
    ];

    /** Paginated archives past this page are thin and get noindex (links on them are still followed). */
    public const MAX_INDEXABLE_PAGE = 10;

    /** Signed-in or utility areas that should never be indexed, whatever the page passes. */
    private const PRIVATE_PREFIXES = [
        'admin', 'dashboard', 'owner', 'login', 'register', 'forgot-password', 'reset-password', 'verify-email',
        'confirm-password', 'two-factor', 'profile', 'settings', 'submit', 'submissions', 'notifications', 'bookmarks',
    ];

    public const DESCRIPTION_MAX = 160;

    /** @var array{site_name: string, title: string, description: string, image: string}|null */
    private ?array $defaults = null;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  array<string, mixed>  $page  the Inertia page object (component, props, url)
     * @return array{title: string, description: string, canonical: string, robots: string, og: array<string, string>, twitter: array<string, string>, json_ld: list<array<string, mixed>>}
     */
    public function forPage(array $page, Request $request): array
    {
        $props = is_array($page['props'] ?? null) ? $page['props'] : [];
        $seo = is_array($props['seo'] ?? null) ? $props['seo'] : [];
        $og = is_array($seo['og'] ?? null) ? $seo['og'] : [];
        $defaults = $this->defaults();
        // Pages without a `seo` prop get their own text from config/page_seo.php rather than the homepage's.
        $fallback = config('page_seo')[$page['component'] ?? ''] ?? [];

        $title = self::text($seo['title'] ?? $og['title'] ?? null) ?? $fallback['title'] ?? $defaults['title'];
        $fullTitle = self::withSiteName($title, $defaults['site_name']);
        $description = self::excerpt(self::text($seo['description'] ?? $og['description'] ?? null) ?? $fallback['description'] ?? $defaults['description']);

        $canonical = self::canonicalUrl(self::text($seo['canonical'] ?? null) ?? $request->fullUrl());
        $robots = self::robots($seo, $request);

        $image = self::absolute(self::text($og['image'] ?? $seo['og_image'] ?? $seo['image'] ?? null) ?? $defaults['image']);
        $type = self::text($og['type'] ?? $seo['type'] ?? null) ?? 'website';

        $ogTags = array_filter([
            'og:site_name' => $defaults['site_name'],
            'og:type' => $type,
            'og:title' => $title,
            'og:description' => $description,
            'og:url' => $canonical,
            'og:image' => $image,
        ], fn ($v) => $v !== null && $v !== '');

        $twitter = array_filter([
            'twitter:card' => $image ? 'summary_large_image' : 'summary',
            'twitter:title' => $title,
            'twitter:description' => $description,
            'twitter:image' => $image,
        ], fn ($v) => $v !== null && $v !== '');

        return [
            'title' => $fullTitle,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => $robots,
            'og' => $ogTags,
            'twitter' => $twitter,
            'json_ld' => self::jsonLd($seo, $props),
        ];
    }

    /**
     * Absolute canonical URL without tracking/sort parameters, without `page=1`, and without a fragment.
     * Other query keys (real filters) are kept in their original order.
     */
    public static function canonicalUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return url('/');
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = url($url);
        }

        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['host'])) {
            return url('/');
        }

        $base = strtolower($parts['scheme'] ?? 'https').'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
        $path = $parts['path'] ?? '';
        if ($path === '/') {
            $path = '';
        }

        $kept = [];
        foreach (explode('&', (string) ($parts['query'] ?? '')) as $pair) {
            if ($pair === '') {
                continue;
            }
            $key = strtolower(urldecode(explode('=', $pair, 2)[0]));
            if ($key === '' || str_starts_with($key, 'utm_') || in_array($key, self::STRIPPED_PARAMS, true)) {
                continue;
            }
            if ($key === 'page' && (int) urldecode(explode('=', $pair, 2)[1] ?? '') <= 1) {
                continue;
            }
            $kept[] = $pair;
        }

        return $base.$path.($kept === [] ? '' : '?'.implode('&', $kept));
    }

    /** "index, follow" unless the page, the path or the query says the URL should stay out of the index. */
    public static function robots(array $seo, Request $request): string
    {
        // The boolean `noindex` is the page's final word when present (controllers adjust it after a shared
        // builder filled in `robots`); a `robots` string is only used when there is no flag.
        if (array_key_exists('noindex', $seo)) {
            if (filter_var($seo['noindex'], FILTER_VALIDATE_BOOLEAN)) {
                return 'noindex, follow';
            }
        } else {
            $explicit = self::text($seo['robots'] ?? null);
            if ($explicit !== null && str_contains(strtolower($explicit), 'noindex')) {
                return self::normalizeRobots($explicit);
            }
        }

        $path = trim($request->path(), '/');
        foreach (['search', ...self::PRIVATE_PREFIXES] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return 'noindex, follow';
            }
        }

        // Internal search results on any listing (forum, products, blog).
        $q = $request->query('q');
        if (is_string($q) && trim($q) !== '') {
            return 'noindex, follow';
        }

        $pageNum = $request->query('page');
        if (is_scalar($pageNum) && (int) $pageNum > self::MAX_INDEXABLE_PAGE) {
            return 'noindex, follow';
        }

        return 'index, follow';
    }

    /**
     * BreadcrumbList for a trail of [name, url] items (the last one is the current page).
     *
     * @param  list<array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    public static function breadcrumbList(array $items): array
    {
        $list = [];
        foreach (array_values($items) as $i => $item) {
            $list[] = [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => (string) $item['name'],
                'item' => self::canonicalUrl((string) $item['url']),
            ];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
    }

    /** JSON for a <script type="application/ld+json"> body: "<" is escaped so user text can never close the tag. */
    public static function encodeJsonLd(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /** @return array{site_name: string, title: string, description: string, image: string} */
    public function defaults(): array
    {
        if ($this->defaults !== null) {
            return $this->defaults;
        }

        $siteName = (string) config('app.name', 'NewMicroSaaS');
        $description = 'Discover, compare, and launch curated micro-SaaS and AI software products with honest community reviews, deals, and daily launches.';
        $title = '';
        $image = '';

        try {
            $siteName = trim((string) $this->settings->get('app_name', $siteName)) ?: $siteName;
            $title = trim((string) $this->settings->get('seo_home_title', ''));
            $description = trim((string) $this->settings->get('seo_home_description', ''))
                ?: trim((string) $this->settings->get('app_description', $description))
                ?: $description;
            $image = trim((string) $this->settings->get('seo_default_og_image', ''))
                ?: trim((string) $this->settings->get('app_logo_url', ''));
        } catch (\Throwable) {
            // Settings table unavailable (fresh install): keep the built-in defaults.
        }

        return $this->defaults = [
            'site_name' => $siteName,
            'title' => $title !== '' ? $title : $siteName.' — Discover the Best Micro-SaaS & AI Tools',
            'description' => $description,
            'image' => $image !== '' ? $image : '/og-image.png',
        ];
    }

    /**
     * Appends the site name when the title lacks it and still fits in PageTitle::MAX characters. Same rule as the
     * client withSiteName() in lib/siteTitle.ts, so server and client titles match.
     */
    public static function withSiteName(string $title, string $siteName): string
    {
        if ($title === '') {
            return $siteName;
        }

        // Letters and digits only, so "New Micro Saas" and "NewMicroSaaS" count as the same name.
        $bare = fn (string $s): string => (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s));
        $name = $bare($siteName);

        if ($name !== '' && str_contains($bare($title), $name)) {
            return $title;
        }
        $full = $title.' — '.$siteName;

        return mb_strlen($full) > PageTitle::MAX ? $title : $full;
    }

    /** @return list<array<string, mixed>> */
    private static function jsonLd(array $seo, array $props): array
    {
        $out = [];
        $add = function (mixed $schema) use (&$out): void {
            if (is_array($schema) && $schema !== [] && (isset($schema['@type']) || isset($schema['@graph']))) {
                $out[] = $schema;
            }
        };

        $given = $seo['json_ld'] ?? null;
        if (is_array($given)) {
            array_is_list($given) ? array_map($add, $given) : $add($given);
        }
        $add($props['structured_data'] ?? null);

        $crumbs = $seo['breadcrumbs'] ?? null;
        if (is_array($crumbs) && count($crumbs) > 1) {
            $valid = array_values(array_filter($crumbs, fn ($c) => is_array($c) && filled($c['name'] ?? null) && filled($c['url'] ?? null)));
            if (count($valid) > 1) {
                $out[] = self::breadcrumbList($valid);
            }
        }

        return $out;
    }

    private static function normalizeRobots(string $robots): string
    {
        $parts = array_values(array_filter(array_map(fn ($p) => strtolower(trim($p)), explode(',', $robots))));

        return implode(', ', $parts);
    }

    private static function excerpt(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        return mb_strlen($text) > self::DESCRIPTION_MAX ? rtrim(mb_substr($text, 0, self::DESCRIPTION_MAX - 1)).'…' : $text;
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private static function absolute(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        return preg_match('#^https?://#i', $url) ? $url : url($url);
    }
}
