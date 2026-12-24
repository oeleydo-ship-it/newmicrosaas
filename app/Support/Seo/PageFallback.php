<?php

namespace App\Support\Seo;

use App\Domain\Content\Services\FooterNavigation;
use App\Domain\Forum\Support\ForumBody;
use App\Support\Security\HtmlSanitizer;
use Illuminate\Support\Str;

/**
 * The page's own heading, text and links as plain HTML, for when the Node renderer (Inertia SSR) is off or down.
 * Without it a crawler that runs no JavaScript gets an empty page with no <h1>. The browser replaces it with the
 * React page, which shows the same heading and content; nothing here is hidden or written only for crawlers.
 */
final class PageFallback
{
    private const MAX_LINKS = 60;

    /** The tools listed on /tools (freeTools in resources/js/lib/toolsApi.ts). */
    private const TOOLS = [
        ['name' => 'Uptime Checker', 'href' => '/tools/uptime-checker'],
        ['name' => 'SEO Checker', 'href' => '/tools/seo-checker'],
        ['name' => 'Site Scan', 'href' => '/tools/site-scan'],
        ['name' => 'UTM Builder', 'href' => '/tools/utm-builder'],
        ['name' => 'Color Contrast Checker', 'href' => '/tools/contrast-checker'],
    ];

    /**
     * @param  array<string, mixed>  $page  the Inertia page object, with `seo_meta` resolved
     * @return array{heading: string, intro: string, text: list<string>, html: string, links: list<array{name: string, url: string, note: string}>, groups: array<string, list<array{name: string, url: string}>>, nav: list<array{name: string, url: string}>, footer: array<string, list<array{name: string, url: string}>>}|null null for pages without a public heading (dashboards, sign-in, admin)
     */
    public static function forPage(array $page): ?array
    {
        // As the browser gets them: paginators, models and enums become plain arrays and strings.
        $props = json_decode((string) json_encode($page['props'] ?? []), true) ?: [];
        $get = fn (string $key): mixed => data_get($props, $key);
        $component = (string) ($page['component'] ?? '');

        $heading = match ($component) {
            'Products/Show', 'Launches/Show' => $get('product.name'),
            'Products/Alternatives' => 'Best '.$get('product.name').' Alternatives',
            'Products/AlternativeToTool' => 'Best '.$get('tool.name').' Alternatives ('.now()->year.')',
            'Categories/Show' => $get('category.name'),
            'Collections/Show' => $get('collection.name'),
            'Compare/Show' => implode(' vs ', array_column((array) $get('products'), 'name')),
            'Blog/Index' => $get('filters.category') ?: ($get('filters.tag_name') ? '#'.$get('filters.tag_name') : 'Blog & Guides'),
            'Blog/Show', 'Forum/Show' => $get('post.title'),
            'Cms/Show' => $get('page.title'),
            'Forum/Index' => $get('active_topic.name') ?? 'Community Forum',
            'Newsletter/Sponsor' => 'Sponsor the '.$get('siteName').' newsletter',
            'Users/Show' => $get('profile.name'),
            default => config('page_seo')[$component]['heading'] ?? null,
        };
        if (! is_string($heading) || trim($heading) === '') {
            return null;
        }

        $intro = match ($component) {
            'Products/Show', 'Products/Alternatives' => $get('product.tagline'),
            'Launches/Show' => $get('launch.tagline'),
            'Categories/Show' => $get('category.description'),
            'Collections/Show' => $get('collection.description'),
            'Blog/Show' => $get('post.excerpt'),
            'Cms/Show' => $get('page.excerpt'),
            'Forum/Show' => null,
            'Users/Show' => $get('profile.bio'),
            default => $get('seo_meta.description'),
        };
        $text = match ($component) {
            'Products/Show' => [$get('product.description'), ...array_map(fn ($f) => trim(($f['title'] ?? '').(filled($f['description'] ?? null) ? ': '.$f['description'] : '')), (array) $get('product.features'))],
            'Launches/Show' => [$get('launch.description')],
            default => [],
        };
        $html = match ($component) {
            'Blog/Show' => self::article((string) $get('post.content')),
            'Cms/Show' => self::article((string) $get('page.content')),
            'Forum/Show' => ForumBody::sanitize((string) $get('post.body_html')),
            default => '',
        };

        return [
            'heading' => trim($heading),
            'intro' => trim((string) $intro),
            'text' => array_values(array_filter(array_map(fn ($t) => trim((string) $t), $text))),
            'html' => $html,
            'links' => self::links($component, $get),
            'groups' => self::groups($component, $get),
            'nav' => self::named((array) $get('cms.nav_pages')),
            'footer' => self::footer((array) $get('cms.footer_pages')),
        ];
    }

    /** Stored HTML or Markdown as safe HTML. The page title is the only <h1>, so headings in the text start at <h2>. */
    private static function article(string $content): string
    {
        if (! HtmlSanitizer::looksLikeHtml($content)) {
            $content = Str::markdown($content, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        }

        return preg_replace('#<(/?)h1\b#i', '<$1h2', HtmlSanitizer::sanitize($content)) ?? '';
    }

    /**
     * The page's other internal links, by heading: page numbers, topics, generated pages. Every indexable page must be
     * linked from somewhere in this HTML (tests/Feature/Seo/InternalLinkingTest.php crawls it).
     *
     * @return array<string, list<array{name: string, url: string}>>
     */
    private static function groups(string $component, callable $get): array
    {
        $groups = match ($component) {
            'Home' => [
                'Categories' => self::named((array) $get('feed.categories'), '/categories/'),
                'More' => [['name' => 'Sponsor the newsletter', 'url' => '/newsletter/sponsor']],
            ],
            'Products/AlternativesIndex' => ['Alternatives by tool' => self::named((array) $get('tools'), '/alternatives/', ' alternatives')],
            'Products/AlternativeToTool' => ['Related alternatives' => self::named((array) $get('related_tools'), '/alternatives/', ' alternatives')],
            'Products/Show' => ['Alternative to' => self::named([
                ...(array) $get('product.alternative_links'),
                ...($get('product.tool_page') ? [['name' => 'Best '.$get('product.name').' alternatives', 'slug' => $get('product.tool_page')]] : []),
            ], '/alternatives/')],
            'Forum/Index' => ['Topics' => self::named((array) $get('topics'), '/forum/t/')],
            default => [],
        };

        $list = match ($component) {
            'Home' => 'listing',
            'Products/Index', 'Categories/Show', 'Products/AlternativesIndex' => 'products',
            'Products/Deals' => 'deals',
            'Launches/Index' => 'launches',
            'Collections/Index' => 'collections',
            'Blog/Index', 'Forum/Index' => 'posts',
            default => null,
        };
        $pages = [];
        foreach ($list === null ? [] : (array) $get($list.'.links') as $link) {
            if (is_string($link['url'] ?? null) && ctype_digit((string) ($link['label'] ?? ''))) {
                $pages[] = ['name' => 'Page '.$link['label'], 'url' => SeoMeta::canonicalUrl($link['url'])];
            }
        }
        if (count($pages) > 1) {
            $groups['Pages'] = $pages;
        }

        return array_filter($groups);
    }

    /** The site footer, as SiteFooter.tsx shows it. @return array<string, list<array{name: string, url: string}>> */
    private static function footer(array $pages): array
    {
        $columns = [];
        foreach (app(FooterNavigation::class)->current()['columns'] as $column) {
            $extra = array_filter($pages, fn ($p) => ($p['group'] ?? null) === $column['title']);
            $columns[$column['title']] = [...$columns[$column['title']] ?? [], ...self::named([...$column['links'], ...$extra])];
        }

        return array_filter($columns);
    }

    /**
     * @param  array<mixed>  $items  rows with a name or label, and an href or a slug under $base
     * @return list<array{name: string, url: string}>
     */
    private static function named(array $items, string $base = '', string $suffix = ''): array
    {
        $links = [];
        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? $item['label'] ?? ''));
            $url = (string) ($item['href'] ?? (($item['slug'] ?? '') !== '' ? $base.$item['slug'] : ''));
            if ($name !== '' && FooterNavigation::isSafeHref($url)) {
                $links[$url] ??= ['name' => $name.$suffix, 'url' => $url];
            }
        }

        return array_values($links);
    }

    /** The items the page lists. @return list<array{name: string, url: string, note: string}> */
    private static function links(string $component, callable $get): array
    {
        [$items, $base] = match ($component) {
            'Home' => [$get('listing.data'), '/products/'],
            'Products/Index', 'Categories/Show', 'Collections/Show', 'Compare/Index', 'Compare/Show', 'Users/Show' => [$get('products.data') ?? $get('products'), '/products/'],
            'Products/AlternativesIndex' => [array_map(fn ($p) => ['href' => "/products/{$p['slug']}/alternatives"] + $p, (array) $get('products.data')), ''],
            'Products/Alternatives', 'Products/AlternativeToTool' => [$get('alternatives'), '/products/'],
            'Products/Deals' => [$get('deals.data'), '/products/'],
            'Products/Show' => [[...array_map(fn ($c) => ['name' => $c['name'], 'href' => '/categories/'.$c['slug']], (array) $get('product.categories')), ...(array) $get('similar')], '/products/'],
            'Tools/Index' => [self::TOOLS, ''],
            'Launches/Index' => [array_map(fn ($l) => ['slug' => $l['slug'], 'name' => $l['product']['name'] ?? '', 'tagline' => $l['tagline'] ?? ''], (array) $get('launches.data')), '/launches/'],
            'Launches/Show' => [[$get('product')], '/products/'],
            'Categories/Index' => [$get('categories'), '/categories/'],
            'Collections/Index' => [$get('collections.data'), '/collections/'],
            'Blog/Index' => [array_filter([$get('featured'), ...(array) $get('posts.data')]), '/blog/'],
            'Blog/Show' => [$get('related'), '/blog/'],
            'Forum/Index' => [$get('posts.data'), '/forum/'],
            'Forum/Show' => [$get('related.threads'), '/forum/'],
            default => [[], '/'],
        };

        $links = [];
        foreach ((array) $items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? $item['title'] ?? ''));
            $slug = (string) ($item['slug'] ?? '');
            $url = $item['href'] ?? ($slug !== '' ? $base.$slug : '');
            if ($name === '' || ! is_string($url) || ! str_starts_with($url, '/')) {
                continue;
            }
            $links[$url] = ['name' => $name, 'url' => $url, 'note' => trim((string) ($item['tagline'] ?? $item['excerpt'] ?? $item['description'] ?? ''))];
        }

        return array_slice(array_values($links), 0, self::MAX_LINKS);
    }
}
