<?php

namespace App\Domain\Tools\Services;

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

    public function __construct(private readonly SafeFetcher $fetcher) {}

    /** @return array{url: string, score: int, response_ms: int, summary: array<string, mixed>, checks: list<array{id: string, label: string, status: string, detail: string}>} */
    public function analyze(string $url): array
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
        ];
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
