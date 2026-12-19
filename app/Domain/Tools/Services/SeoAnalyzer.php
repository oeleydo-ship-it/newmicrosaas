<?php

namespace App\Domain\Tools\Services;

use App\Domain\Extraction\Services\ImageOptimizer;
use App\Support\Security\FetchFailedException;
use App\Support\Security\FetchedPage;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;

/**
 * On-page SEO audit of one public URL for the free SEO Checker tool. Every request goes through SafeFetcher (public
 * addresses only, pinned DNS, capped redirects/body/time). Returns a 0-100 score and a list of checks, each
 * pass / warn / fail with a short explanation. All values are plain strings: the page renders them as text.
 *
 * @throws UnsafeUrlException|FetchFailedException when the page itself cannot be fetched
 */
class SeoAnalyzer
{
    private const PASS = 'pass';
    private const WARN = 'warn';
    private const FAIL = 'fail';

    /** Raster types accepted for the social-card preview image (never SVG). */
    private const PREVIEW_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    /** Elements that client-side frameworks mount into; an empty one hints the HTML is filled in by JavaScript. */
    private const MOUNT_IDS = ['root', 'app', '__next', '__nuxt', 'svelte', '___gatsby', 'q-app'];

    public function __construct(
        private readonly SafeFetcher $fetcher,
        private readonly ImageOptimizer $optimizer,
    ) {}

    /** @return array{url: string, score: int, response_ms: int, summary: array<string, mixed>, checks: list<array{id: string, label: string, status: string, detail: string}>, social: array<string, mixed>, rendering: array<string, mixed>} */
    /** @param bool $withPreviewImage fetch the social image for an inline preview (the public tool); stored audits skip it */
    public function analyze(string $url, bool $withPreviewImage = true): array
    {
        $started = hrtime(true);
        $page = $this->fetcher->withLimits(totalTimeoutSeconds: 10)->get($url);
        $ms = (int) round((hrtime(true) - $started) / 1_000_000);

        $dom = $this->parse($page->body);
        $xp = new \DOMXPath($dom);

        $checks = [];
        $add = function (string $id, string $label, int $weight, string $status, string $detail) use (&$checks) {
            $checks[] = compact('id', 'label', 'weight', 'status', 'detail');
        };

        // --- Transport ---------------------------------------------------------------------------------------------
        $https = str_starts_with(strtolower($page->finalUrl), 'https://');
        $add('https', 'HTTPS', 10, $https ? self::PASS : self::FAIL, $https
            ? 'The page is served securely over HTTPS.'
            : 'The page is served over plain HTTP. Search engines favour HTTPS and browsers mark HTTP pages "Not secure".');

        $redirects = count($page->redirects);
        $add('redirects', 'Redirects', 4, $redirects <= 1 ? self::PASS : self::WARN, match (true) {
            $redirects === 0 => 'No redirects before the final page.',
            $redirects === 1 => 'One redirect before the final page, which is fine.',
            default => "{$redirects} redirects before the final page. Link directly to the final URL to save crawl budget and load time.",
        });

        $add('speed', 'Response time', 6, $ms < 800 ? self::PASS : ($ms < 2000 ? self::WARN : self::FAIL),
            "The server answered in {$ms} ms.".($ms >= 800 ? ' Aim for under 800 ms: slow responses hurt rankings and Core Web Vitals.' : ''));

        // --- Head tags ---------------------------------------------------------------------------------------------
        $title = $this->text($xp, '//head/title') ?? $this->text($xp, '//title');
        $titleLen = $title === null ? 0 : mb_strlen($title);
        $add('title', 'Title tag', 10, match (true) {
            $title === null || $titleLen === 0 => self::FAIL,
            $titleLen >= 30 && $titleLen <= 60 => self::PASS,
            default => self::WARN,
        }, $title === null || $titleLen === 0
            ? 'No <title> tag. The title is the headline shown in search results.'
            : "{$titleLen} characters. ".($titleLen >= 30 && $titleLen <= 60 ? 'Good length.' : 'Aim for 30-60 characters so it is descriptive and not cut off in results.'));

        $description = $this->attr($xp, '//meta[translate(@name,"DESCRIPTION","description")="description"]', 'content');
        $descLen = $description === null ? 0 : mb_strlen($description);
        $add('description', 'Meta description', 10, match (true) {
            $descLen === 0 => self::FAIL,
            $descLen >= 70 && $descLen <= 160 => self::PASS,
            default => self::WARN,
        }, $descLen === 0
            ? 'No meta description. Search engines may then show a random snippet from the page.'
            : "{$descLen} characters. ".($descLen >= 70 && $descLen <= 160 ? 'Good length.' : 'Aim for 70-160 characters that summarise the page and invite the click.'));

        $robots = strtolower((string) $this->attr($xp, '//meta[translate(@name,"ROBTS","robts")="robots"]', 'content'));
        $noindex = str_contains($robots, 'noindex');
        $add('indexable', 'Indexable', 10, $noindex ? self::FAIL : self::PASS, $noindex
            ? 'A robots meta tag tells search engines NOT to index this page (noindex).'
            : 'No noindex directive: search engines may index this page.');

        $canonical = $this->attr($xp, '//link[translate(@rel,"CANONICAL","canonical")="canonical"]', 'href');
        $add('canonical', 'Canonical URL', 5, $canonical ? self::PASS : self::WARN, $canonical
            ? 'Canonical URL: '.mb_strimwidth($canonical, 0, 200, '…')
            : 'No canonical link. Add <link rel="canonical"> to avoid duplicate-content issues.');

        $lang = $this->attr($xp, '//html', 'lang');
        $add('lang', 'Language', 3, $lang ? self::PASS : self::WARN, $lang
            ? "Declared language: {$lang}."
            : 'No lang attribute on <html>. Declaring the language helps search engines and screen readers.');

        $viewport = $this->attr($xp, '//meta[translate(@name,"VIEWPORT","viewport")="viewport"]', 'content');
        $add('viewport', 'Mobile viewport', 6, $viewport ? self::PASS : self::FAIL, $viewport
            ? 'A responsive viewport is set, so the page can render well on phones.'
            : 'No viewport meta tag. Google indexes mobile-first, so the page may render poorly on phones.');

        $favicon = $xp->query('//link[contains(translate(@rel,"ICON","icon"),"icon")]')->length > 0;
        $add('favicon', 'Favicon', 2, $favicon ? self::PASS : self::WARN, $favicon
            ? 'A favicon is declared.'
            : 'No favicon link. Search results and browser tabs show a site icon.');

        // --- Social -------------------------------------------------------------------------------------------------
        $og = array_filter([
            'og:title' => $this->attr($xp, '//meta[@property="og:title"]', 'content'),
            'og:description' => $this->attr($xp, '//meta[@property="og:description"]', 'content'),
            'og:image' => $this->attr($xp, '//meta[@property="og:image"]', 'content'),
        ]);
        $missingOg = array_diff(['og:title', 'og:description', 'og:image'], array_keys($og));
        $add('open_graph', 'Open Graph tags', 5, count($og) === 3 ? self::PASS : (count($og) > 0 ? self::WARN : self::FAIL), count($og) === 3
            ? 'og:title, og:description and og:image are set, so shared links get a rich preview.'
            : 'Missing '.implode(', ', $missingOg).'. These control how links look when shared on social media and chat apps.');

        $twitter = $this->attr($xp, '//meta[@name="twitter:card"]', 'content');
        $add('twitter_card', 'Twitter / X card', 2, $twitter ? self::PASS : self::WARN, $twitter
            ? "Card type: {$twitter}."
            : 'No twitter:card meta tag. Add one (e.g. summary_large_image) for rich previews on X.');

        // --- Content ------------------------------------------------------------------------------------------------
        $h1s = $xp->query('//h1');
        $h1Count = $h1s->length;
        $h1Text = $h1Count > 0 ? $this->clean($h1s->item(0)->textContent) : null;
        $add('h1', 'H1 heading', 8, $h1Count === 1 ? self::PASS : ($h1Count === 0 ? self::FAIL : self::WARN), match (true) {
            $h1Count === 0 => 'No <h1> heading. Each page should have one main heading describing its topic.',
            $h1Count === 1 => 'One H1: '.mb_strimwidth((string) $h1Text, 0, 120, '…'),
            default => "{$h1Count} H1 headings. Use a single H1 and H2-H6 for sub-sections.",
        });

        $h2Count = $xp->query('//h2')->length;
        $add('headings', 'Heading structure', 3, $h2Count > 0 ? self::PASS : self::WARN, $h2Count > 0
            ? "{$h2Count} H2 sub-headings structure the content."
            : 'No H2 sub-headings. Sub-headings help readers and search engines understand the page.');

        $words = $this->wordCount($dom);
        $add('content', 'Content length', 4, $words >= 300 ? self::PASS : ($words >= 100 ? self::WARN : self::FAIL),
            "About {$words} words of visible text.".($words < 300 ? ' Pages with under ~300 words often rank poorly; explain what you offer in more depth.' : ''));

        $images = $xp->query('//img');
        $noAlt = 0;
        foreach ($images as $img) {
            /** @var \DOMElement $img */
            if (! $img->hasAttribute('alt')) {
                $noAlt++;
            }
        }
        $imgCount = $images->length;
        $add('image_alt', 'Image alt text', 5, match (true) {
            $noAlt === 0 => self::PASS,
            $noAlt * 2 > $imgCount => self::FAIL,
            default => self::WARN,
        }, $imgCount === 0
            ? 'No images on the page.'
            : ($noAlt === 0 ? "All {$imgCount} images have alt text." : "{$noAlt} of {$imgCount} images have no alt attribute. Alt text helps image search and accessibility."));

        $jsonLd = $xp->query('//script[@type="application/ld+json"]')->length;
        $add('structured_data', 'Structured data', 4, $jsonLd > 0 ? self::PASS : self::WARN, $jsonLd > 0
            ? "{$jsonLd} JSON-LD block(s) found, which can earn rich results."
            : 'No JSON-LD structured data. Schema.org markup (Organization, Product, Article...) can earn rich results.');

        [$internal, $external] = $this->countLinks($xp, $page->finalUrl);
        $add('links', 'Internal links', 2, $internal > 0 ? self::PASS : self::WARN,
            "{$internal} internal and {$external} external links.".($internal === 0 ? ' Link to your other pages so crawlers can discover them.' : ''));

        $rendering = $this->renderingHints($dom, $xp, $words);
        if ($rendering['level'] !== 'none') {
            // Content-based checks read the HTML before any JavaScript runs; say so where it matters.
            foreach ($checks as &$c) {
                if (in_array($c['id'], ['content', 'h1', 'headings', 'image_alt', 'links'], true)) {
                    $c['detail'] .= ' (Based on the HTML before JavaScript runs; see the rendering note.)';
                }
            }
            unset($c);
        }

        // --- Site files ---------------------------------------------------------------------------------------------
        $origin = $this->origin($page->finalUrl);
        $robotsTxt = $this->fetchText($origin.'/robots.txt', ['text/plain']);
        $blocksAll = $robotsTxt !== null && $this->robotsBlocksAll($robotsTxt);
        $add('robots_txt', 'robots.txt', 3, $robotsTxt === null ? self::WARN : ($blocksAll ? self::FAIL : self::PASS), match (true) {
            $robotsTxt === null => 'No robots.txt found. It tells crawlers what to index and where your sitemap is.',
            $blocksAll => 'robots.txt blocks all crawlers from the whole site (Disallow: /).',
            default => 'robots.txt found.',
        });

        $sitemapUrl = $this->sitemapFromRobots((string) $robotsTxt) ?? $origin.'/sitemap.xml';
        $sitemap = $this->exists($sitemapUrl, ['application/xml', 'text/xml']);
        $add('sitemap', 'XML sitemap', 4, $sitemap ? self::PASS : self::WARN, $sitemap
            ? 'XML sitemap found: '.mb_strimwidth($sitemapUrl, 0, 200, '…')
            : 'No XML sitemap found at /sitemap.xml or in robots.txt. A sitemap helps search engines find every page.');

        $total = array_sum(array_column($checks, 'weight'));
        $earned = array_sum(array_map(fn ($c) => $c['weight'] * match ($c['status']) {
            self::PASS => 1.0,
            self::WARN => 0.5,
            default => 0.0,
        }, $checks));

        return [
            'url' => $page->finalUrl,
            'score' => (int) round($earned / max(1, $total) * 100),
            'response_ms' => $ms,
            'summary' => [
                'title' => $title !== null ? mb_strimwidth($title, 0, 200, '…') : null,
                'description' => $description !== null ? mb_strimwidth($description, 0, 400, '…') : null,
                'h1' => $h1Text !== null ? mb_strimwidth($h1Text, 0, 200, '…') : null,
                'words' => $words,
                'images' => $imgCount,
                'status_code' => $page->status,
            ],
            'checks' => array_map(fn ($c) => array_diff_key($c, ['weight' => true]), $checks),
            'social' => $this->socialCard($xp, $page->finalUrl, $title, $description, $withPreviewImage),
            'rendering' => $rendering,
        ];
    }

    /**
     * What a shared link would look like, from the same tags social networks read (with their usual fallbacks).
     * The image is fetched through SafeFetcher and re-encoded, so the visitor's browser never contacts the site.
     *
     * @return array<string, mixed>
     */
    private function socialCard(\DOMXPath $xp, string $pageUrl, ?string $title, ?string $description, bool $fetchImage = true): array
    {
        $meta = fn (string $key) => $this->attr($xp, '//meta[@property="'.$key.'"]', 'content')
            ?? $this->attr($xp, '//meta[@name="'.$key.'"]', 'content');

        $ogTitle = $meta('og:title');
        $ogDescription = $meta('og:description');
        $ogImage = $this->absoluteUrl($meta('og:image'), $pageUrl);
        $twImage = $this->absoluteUrl($meta('twitter:image') ?? $meta('twitter:image:src'), $pageUrl);
        $card = strtolower((string) $meta('twitter:card'));

        $clip = fn (?string $v, int $n) => $v === null ? null : mb_strimwidth($v, 0, $n, '…');
        $imageUrl = $ogImage ?? $twImage;

        $notes = [];
        if ($ogTitle === null) {
            $notes[] = $title !== null ? 'No og:title: networks fall back to the <title> tag.' : 'No og:title or <title>: networks may show the bare link.';
        }
        if ($ogDescription === null) {
            $notes[] = $description !== null ? 'No og:description: networks fall back to the meta description.' : 'No og:description or meta description.';
        }
        if ($imageUrl === null) {
            $notes[] = 'No og:image or twitter:image, so shared links show no picture.';
        }
        if ($card === '') {
            $notes[] = 'No twitter:card: X shows a small "summary" card if it shows one at all.';
        }
        if ($twImage !== null && $ogImage !== null && $twImage !== $ogImage) {
            $notes[] = 'X uses a different image (twitter:image) from other networks; the preview shows og:image.';
        }

        $image = match (true) {
            $imageUrl === null => null,
            $fetchImage => $this->previewImage($imageUrl),
            default => ['url' => mb_strimwidth($imageUrl, 0, 500, '…'), 'status' => 'not_checked', 'preview' => null, 'width' => 0, 'height' => 0],
        };
        if ($image !== null && $image['status'] === 'ok' && ($image['width'] < 600 || $image['height'] < 315)) {
            $notes[] = "The image is {$image['width']}×{$image['height']} px. Use at least 1200×630 px for sharp large previews.";
        } elseif ($image !== null && $image['status'] === 'unreachable') {
            $notes[] = 'The image could not be loaded as a PNG, JPEG, WebP or GIF from a public address, so networks may not show it either.';
        }

        return [
            'title' => $clip($ogTitle ?? $title, 200),
            'description' => $clip($ogDescription ?? $description, 300),
            'site_name' => $clip($meta('og:site_name'), 100),
            'host' => strtolower((string) parse_url($pageUrl, PHP_URL_HOST)),
            'twitter' => [
                'card' => $card !== '' ? $card : null,
                'title' => $clip($meta('twitter:title') ?? $ogTitle ?? $title, 200),
                'description' => $clip($meta('twitter:description') ?? $ogDescription ?? $description, 300),
            ],
            'image' => $image,
            'notes' => $notes,
        ];
    }

    /** @return array{url: string, status: string, preview: ?string, width: int, height: int} */
    private function previewImage(string $url): array
    {
        $result = ['url' => mb_strimwidth($url, 0, 500, '…'), 'status' => 'unreachable', 'preview' => null, 'width' => 0, 'height' => 0];

        try {
            $bytes = $this->fetcher->withLimits(self::PREVIEW_IMAGE_TYPES, 5 * 1024 * 1024, 5)->get($url)->body;
            $size = @getimagesizefromstring($bytes);
            $thumb = $this->optimizer->thumbnail($bytes, 600);
        } catch (\Throwable) {
            return $result;
        }

        return [
            'url' => $result['url'],
            'status' => 'ok',
            // Re-encoded WebP served inline: no third-party request from the visitor, no SVG or script content.
            'preview' => 'data:image/webp;base64,'.base64_encode($thumb->bytes),
            'width' => (int) ($size[0] ?? $thumb->width),
            'height' => (int) ($size[1] ?? $thumb->height),
        ];
    }

    private function absoluteUrl(?string $href, string $base): ?string
    {
        $href = trim((string) $href);
        if ($href === '' || preg_match('/^(data|javascript|blob):/i', $href)) {
            return null;
        }
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $p = parse_url($base);
        $scheme = $p['scheme'] ?? 'https';
        if (str_starts_with($href, '//')) {
            return $scheme.':'.$href;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return null; // another scheme (ftp:, mailto: ...)
        }
        $origin = $this->origin($base);
        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $p['path'] ?? '/') ?: '/';

        return $origin.$dir.$href;
    }

    /**
     * Heuristic only: this tool never runs JavaScript, so it cannot know what a browser would render. It reports
     * "likely" / "possible" with the signals it saw, and never claims content is missing.
     *
     * @return array{level: string, words: int, signals: list<string>, message: ?string}
     */
    private function renderingHints(\DOMDocument $dom, \DOMXPath $xp, int $words): array
    {
        $signals = [];

        foreach (self::MOUNT_IDS as $id) {
            $node = $xp->query('//body//*[@id="'.$id.'"]')->item(0);
            if ($node !== null && mb_strlen($this->clean($node->textContent)) < 40) {
                $signals[] = "an empty app container (#{$id})";
                break;
            }
        }
        if ($xp->query('//body//app-root')->length > 0 && mb_strlen($this->clean((string) $xp->query('//body//app-root')->item(0)?->textContent)) < 40) {
            $signals[] = 'an empty <app-root> element';
        }

        foreach ($xp->query('//noscript') as $ns) {
            if (preg_match('/enable javascript|javascript (is )?(required|disabled)|requires javascript|turn on javascript/i', $ns->textContent)) {
                $signals[] = 'a <noscript> message asking visitors to enable JavaScript';
                break;
            }
        }

        $scripts = $xp->query('//script[@src]')->length;
        if ($scripts >= 3 && $words < 150) {
            $signals[] = "{$scripts} external scripts with little text";
        }

        $level = match (true) {
            $words < 50 && $signals !== [] => 'likely',
            $words < 150 && $signals !== [] => 'possible',
            default => 'none',
        };

        $message = $level === 'none' ? null : sprintf(
            '%s The HTML we fetched has about %d words of visible text and contains %s. This checker reads the HTML without running JavaScript, '
            .'so the content, heading, image and link checks may not match what visitors see. This does not mean the content is missing: '
            .'search engines that render JavaScript may see the full page. Compare with a tool that renders the page to be sure.',
            $level === 'likely' ? 'This page is probably rendered with JavaScript.' : 'This page may be rendered with JavaScript.',
            $words,
            implode(', ', $signals),
        );

        return ['level' => $level, 'words' => $words, 'signals' => $signals, 'message' => $message];
    }

    private function parse(string $html): \DOMDocument
    {
        $dom = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // The XML prolog makes libxml read the bytes as UTF-8 instead of ISO-8859-1. No network, no entities.
        $dom->loadHTML('<?xml encoding="UTF-8">'.($html === '' ? '<html></html>' : $html), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }

    private function text(\DOMXPath $xp, string $query): ?string
    {
        $node = $xp->query($query)->item(0);

        return $node === null ? null : $this->clean($node->textContent);
    }

    private function attr(\DOMXPath $xp, string $query, string $attribute): ?string
    {
        $node = $xp->query($query)->item(0);
        if (! $node instanceof \DOMElement || ! $node->hasAttribute($attribute)) {
            return null;
        }
        $value = $this->clean($node->getAttribute($attribute));

        return $value === '' ? null : $value;
    }

    private function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    private function wordCount(\DOMDocument $dom): int
    {
        $body = $dom->getElementsByTagName('body')->item(0);
        if ($body === null) {
            return 0;
        }
        $clone = $body->cloneNode(true);
        foreach (['script', 'style', 'noscript', 'template', 'svg'] as $tag) {
            /** @var \DOMElement $clone */
            $nodes = iterator_to_array($clone->getElementsByTagName($tag));
            foreach ($nodes as $n) {
                $n->parentNode?->removeChild($n);
            }
        }

        return count(preg_split('/\s+/u', $this->clean($clone->textContent), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** @return array{int, int} */
    private function countLinks(\DOMXPath $xp, string $base): array
    {
        $host = strtolower((string) parse_url($base, PHP_URL_HOST));
        $internal = $external = 0;
        foreach ($xp->query('//a[@href]') as $a) {
            /** @var \DOMElement $a */
            $href = trim($a->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel|javascript):/i', $href)) {
                continue;
            }
            $linkHost = strtolower((string) parse_url($href, PHP_URL_HOST));
            ($linkHost === '' || $linkHost === $host) ? $internal++ : $external++;
        }

        return [$internal, $external];
    }

    private function origin(string $url): string
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '');
    }

    /** @param list<string> $types */
    private function fetchText(string $url, array $types): ?string
    {
        try {
            return $this->fetcher->withLimits($types, 64 * 1024, 5)->get($url)->body;
        } catch (UnsafeUrlException|FetchFailedException|\Throwable) {
            return null;
        }
    }

    /** @param list<string> $types */
    private function exists(string $url, array $types): bool
    {
        try {
            $this->fetcher->withLimits($types, 64 * 1024, 5)->get($url);

            return true;
        } catch (UnsafeUrlException $e) {
            return $e->reason === 'body_too_large'; // a big sitemap is still a sitemap; HTML fallbacks are not
        } catch (\Throwable) {
            return false;
        }
    }

    private function robotsBlocksAll(string $robots): bool
    {
        $applies = false;
        foreach (preg_split('/\r\n|\r|\n/', $robots) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*/', '', $line));
            if (preg_match('/^user-agent:\s*(.+)$/i', $line, $m)) {
                $applies = trim($m[1]) === '*';
            } elseif ($applies && preg_match('/^disallow:\s*\/\s*$/i', $line)) {
                return true;
            }
        }

        return false;
    }

    private function sitemapFromRobots(string $robots): ?string
    {
        if (preg_match('/^\s*sitemap:\s*(https?:\/\/\S+)/im', $robots, $m)) {
            return $m[1];
        }

        return null;
    }
}
