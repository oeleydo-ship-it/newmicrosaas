<?php

namespace App\Domain\Tools\Services;

use App\Domain\Extraction\Services\ImageOptimizer;
use App\Domain\Tools\Support\RobotsTxt;
use App\Domain\Tools\Support\SiteUrl;
use App\Support\Security\FetchedPage;
use App\Support\Security\FetchFailedException;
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

    /** Report sections; anything not listed is "Technical". */
    private const GROUPS = [
        'indexable' => 'Indexing', 'x_robots' => 'Indexing', 'canonical' => 'Indexing', 'canonical_target' => 'Indexing',
        'robots_txt' => 'Indexing', 'sitemap' => 'Indexing', 'no_js_content' => 'Indexing', 'redirects' => 'Indexing',
        'title' => 'Content', 'description' => 'Content', 'h1' => 'Content', 'headings' => 'Content', 'heading_order' => 'Content',
        'content' => 'Content', 'lang' => 'Content', 'image_alt' => 'Content', 'links' => 'Content', 'link_text' => 'Content', 'url_structure' => 'Content',
        'speed' => 'Performance', 'compression' => 'Performance', 'page_size' => 'Performance', 'render_blocking' => 'Performance', 'image_size' => 'Performance',
        'open_graph' => 'Sharing and rich results', 'twitter_card' => 'Sharing and rich results', 'structured_data' => 'Sharing and rich results',
        'schema_valid' => 'Sharing and rich results',
    ];

    /** Elements that client-side frameworks mount into; an empty one hints the HTML is filled in by JavaScript. */
    private const MOUNT_IDS = ['root', 'app', '__next', '__nuxt', 'svelte', '___gatsby', 'q-app'];

    public function __construct(
        private readonly SafeFetcher $fetcher,
        private readonly ImageOptimizer $optimizer,
    ) {}

    /**
     * Fetch one URL and audit it.
     *
     * @param  bool  $withPreviewImage  fetch the social image for an inline preview (the public tool); stored audits skip it
     * @param  PageRenderer|null  $renderer  when given, pages that look JavaScript-rendered are audited after rendering
     * @return array<string, mixed>
     */
    public function analyze(string $url, bool $withPreviewImage = true, ?PageRenderer $renderer = null): array
    {
        [$page, $ms] = $this->fetchPage($url);
        $rendered = $renderer !== null && $this->looksClientRendered($page->body) ? $renderer->render($page->finalUrl) : null;

        return $this->inspect($page, $ms, $rendered, $this->siteFiles($page->finalUrl), $withPreviewImage);
    }

    /** @return array{FetchedPage, int} the page and the milliseconds it took */
    public function fetchPage(string $url): array
    {
        $started = hrtime(true);
        $page = $this->fetcher->withLimits(totalTimeoutSeconds: 10)->get($url);

        return [$page, (int) round((hrtime(true) - $started) / 1_000_000)];
    }

    /** Cheap look at the raw HTML: is it worth opening this page in the browser? */
    public function looksClientRendered(string $html): bool
    {
        $dom = $this->parse($html);

        return $this->renderingHints($dom, new \DOMXPath($dom), $this->wordCount($dom))['level'] !== 'none';
    }

    /**
     * robots.txt and sitemap of the page's site.
     *
     * @return array{robots: ?string, sitemap_url: string, sitemap_found: bool}
     */
    public function siteFiles(string $url): array
    {
        $origin = $this->origin($url);
        $robots = $this->fetchText($origin.'/robots.txt', ['text/plain']);
        $sitemapUrl = $robots !== null ? ((new RobotsTxt($robots))->sitemaps()[0] ?? null) : null;
        $sitemapUrl ??= $origin.'/sitemap.xml';

        return ['robots' => $robots, 'sitemap_url' => $sitemapUrl, 'sitemap_found' => $this->exists($sitemapUrl, ['application/xml', 'text/xml'])];
    }

    /**
     * Audit a page that was already fetched. No request is made here except the optional social preview image.
     *
     * @param  string|null  $renderedHtml  the DOM after JavaScript ran; checks then describe what visitors see
     * @param  array{robots: ?string, sitemap_url: string, sitemap_found: bool}|null  $siteFiles  null leaves the site-wide checks out
     * @return array{url: string, score: int, response_ms: int, summary: array<string, mixed>, checks: list<array{id: string, group: string, label: string, status: string, detail: string}>, social: array<string, mixed>, rendering: array<string, mixed>, internal_links: list<string>}
     */
    public function inspect(FetchedPage $page, int $ms, ?string $renderedHtml = null, ?array $siteFiles = null, bool $withPreviewImage = false): array
    {
        $rawHtml = $this->toUtf8($page->body, $page->headers['content-type'] ?? '');
        $rawDom = $this->parse($rawHtml);
        $rawXp = new \DOMXPath($rawDom);
        $rawWords = $this->wordCount($rawDom);
        $rendering = $this->renderingHints($rawDom, $rawXp, $rawWords);

        $dom = $renderedHtml !== null ? $this->parse($renderedHtml) : $rawDom;
        $xp = $renderedHtml !== null ? new \DOMXPath($dom) : $rawXp;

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
        $noindex = (bool) preg_match('/\b(noindex|none)\b/', $robots);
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

        [$internal, $external, $internalLinks] = $this->links($xp, $page->finalUrl);
        $add('links', 'Internal links', 2, $internal > 0 ? self::PASS : self::WARN,
            "{$internal} internal and {$external} external links.".($internal === 0 ? ' Link to your other pages so crawlers can discover them.' : ''));

        $this->technicalChecks($add, $page, $rawHtml, $rawXp, $xp, $canonical);

        if ($renderedHtml !== null) {
            $rendering = $this->renderedNote($rendering, $rawWords, $words);
            $missing = $words > 0 ? 1 - min(1, $rawWords / $words) : 0;
            $add('no_js_content', 'Content without JavaScript', 6, $missing < 0.3 ? self::PASS : ($missing < 0.8 ? self::WARN : self::FAIL),
                "The HTML has about {$rawWords} words before JavaScript runs and {$words} after.".($missing < 0.3
                    ? ' Crawlers that skip JavaScript still see most of the page.'
                    : ' Many crawlers and AI assistants do not run JavaScript, so they miss the rest. Use server-side rendering or pre-rendering.'));
        } elseif ($rendering['level'] !== 'none') {
            // Content-based checks read the HTML before any JavaScript runs; say so where it matters.
            foreach ($checks as &$c) {
                if (in_array($c['id'], ['content', 'h1', 'headings', 'heading_order', 'image_alt', 'links'], true)) {
                    $c['detail'] .= ' (Based on the HTML before JavaScript runs; see the rendering note.)';
                }
            }
            unset($c);
        }

        if ($siteFiles !== null) {
            $robotsTxt = $siteFiles['robots'];
            $blocksAll = $robotsTxt !== null && ! (new RobotsTxt($robotsTxt))->allows('/');
            $add('robots_txt', 'robots.txt', 3, $robotsTxt === null ? self::WARN : ($blocksAll ? self::FAIL : self::PASS), match (true) {
                $robotsTxt === null => 'No robots.txt found. It tells crawlers what to index and where your sitemap is.',
                $blocksAll => 'robots.txt blocks all crawlers from the whole site (Disallow: /).',
                default => 'robots.txt found.',
            });
            $add('sitemap', 'XML sitemap', 4, $siteFiles['sitemap_found'] ? self::PASS : self::WARN, $siteFiles['sitemap_found']
                ? 'XML sitemap found: '.mb_strimwidth($siteFiles['sitemap_url'], 0, 200, '…')
                : 'No XML sitemap found at /sitemap.xml or in robots.txt. A sitemap helps search engines find every page.');
        }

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
                'html_kb' => (int) ceil(strlen($page->body) / 1024),
                'noindex' => $noindex || $this->headerNoindex($page),
                'canonical' => $canonical !== null ? mb_strimwidth($canonical, 0, 500, '…') : null,
            ],
            'checks' => array_map(fn ($c) => ['group' => self::GROUPS[$c['id']] ?? 'Technical'] + array_diff_key($c, ['weight' => true]), $checks),
            'social' => $this->socialCard($xp, $page->finalUrl, $title, $description, $withPreviewImage),
            'rendering' => $rendering,
            'internal_links' => $internalLinks,
        ];
    }

    /** Checks on the response itself and on how the HTML is put together. */
    private function technicalChecks(callable $add, FetchedPage $page, string $rawHtml, \DOMXPath $rawXp, \DOMXPath $xp, ?string $canonical): void
    {
        $https = str_starts_with(strtolower($page->finalUrl), 'https://');
        $headers = $page->headers;

        $blocked = $this->headerNoindex($page);
        $add('x_robots', 'X-Robots-Tag header', $blocked ? 8 : 1, $blocked ? self::FAIL : self::PASS, $blocked
            ? 'The server sends an X-Robots-Tag header with noindex, which keeps this page out of search results even without a meta tag.'
            : 'No indexing block in the response headers.');

        if ($canonical !== null) {
            $count = $xp->query('//link[translate(@rel,"CANONICAL","canonical")="canonical"]')->length;
            $target = SiteUrl::resolve($canonical, $page->finalUrl);
            $same = $target !== null && SiteUrl::sameAddress($target, $page->finalUrl);
            $absolute = (bool) preg_match('#^https?://#i', $canonical);
            $add('canonical_target', 'Canonical target', 4, $count === 1 && $same && $absolute ? self::PASS : self::WARN, match (true) {
                $count > 1 => "{$count} canonical links on one page. Search engines may ignore all of them; keep one.",
                ! $same => 'The canonical link points to a different address, so search engines may index that page instead of this one. Check that this is intended.',
                ! $absolute => 'The canonical link is a relative URL. Use the full address, including https://.',
                default => 'The canonical link points to this page.',
            });
        }

        $order = [];
        foreach ($xp->query('//h1|//h2|//h3|//h4|//h5|//h6') as $h) {
            $order[] = (int) substr(strtolower($h->nodeName), 1);
        }
        $skip = null;
        foreach ($order as $i => $level) {
            if ($i > 0 && $level > $order[$i - 1] + 1) {
                $skip = "H{$order[$i - 1]} is followed by H{$level}";
                break;
            }
        }
        if ($order !== []) {
            $add('heading_order', 'Heading order', 2, $skip === null ? self::PASS : self::WARN, $skip === null
                ? 'Headings step down one level at a time.'
                : "{$skip}, skipping a level. Keep headings in order so the outline is clear to screen readers and search engines.");
        }

        $blocks = $xp->query('//script[@type="application/ld+json"]');
        if ($blocks->length > 0) {
            $broken = 0;
            $types = [];
            foreach ($blocks as $block) {
                $data = json_decode(trim($block->textContent), true);
                is_array($data) ? array_push($types, ...$this->schemaTypes($data)) : $broken++;
            }
            $types = array_slice(array_values(array_unique($types)), 0, 8);
            $add('schema_valid', 'Structured data validity', 3, $broken > 0 ? self::FAIL : ($types === [] ? self::WARN : self::PASS), match (true) {
                $broken > 0 => "{$broken} of {$blocks->length} JSON-LD block(s) are not valid JSON, so search engines ignore them.",
                $types === [] => 'The JSON-LD has no @type, so search engines cannot tell what it describes.',
                default => 'Valid JSON-LD describing: '.mb_strimwidth(implode(', ', $types), 0, 160, '…').'.',
            });
        }

        if ($https) {
            $insecure = 0;
            $resources = $xp->query('//img/@src|//script/@src|//iframe/@src|//source/@src|//video/@src|//audio/@src|//link[contains(@rel,"stylesheet")]/@href');
            foreach ($resources as $src) {
                $insecure += str_starts_with(strtolower(trim($src->nodeValue)), 'http://') ? 1 : 0;
            }
            if ($resources->length > 0) {
                $add('mixed_content', 'Secure resources', 4, $insecure === 0 ? self::PASS : self::FAIL, $insecure === 0
                    ? 'Images, scripts and styles load over HTTPS.'
                    : "{$insecure} resource(s) load over plain HTTP on this HTTPS page. Browsers block or warn about them.");
            }

            $hsts = isset($headers['strict-transport-security']);
            $add('hsts', 'HSTS header', 1, $hsts ? self::PASS : self::WARN, $hsts
                ? 'Strict-Transport-Security is set, so browsers always use HTTPS.'
                : 'No Strict-Transport-Security header. It makes browsers use HTTPS on every visit.');
        }

        $kb = (int) ceil(strlen($page->body) / 1024);
        $compressed = trim($headers['content-encoding'] ?? '') !== '';
        if ($compressed || $kb > 2) { // tiny pages gain nothing from compression
            $add('compression', 'Compression', 3, $compressed ? self::PASS : self::WARN, $compressed
                ? 'The HTML is compressed ('.mb_strimwidth($headers['content-encoding'], 0, 20).').'
                : "The {$kb} KB of HTML is sent uncompressed. Turn on gzip or Brotli on your server.");
        }
        $add('page_size', 'HTML size', $kb <= 500 ? 1 : 3, $kb <= 500 ? self::PASS : ($kb <= 1500 ? self::WARN : self::FAIL),
            "The HTML is {$kb} KB.".($kb > 500 ? ' Large documents load slowly on phones and crawlers may cut them off. Move inline data and scripts out of the page.' : ''));

        $blocking = $rawXp->query('//head//script[@src and not(@async) and not(@defer) and not(translate(@type,"MODULE","module")="module")]')->length;
        $add('render_blocking', 'Render-blocking scripts', 2, $blocking === 0 ? self::PASS : self::WARN, $blocking === 0
            ? 'No scripts in the head hold up the first paint.'
            : "{$blocking} script(s) in the head block rendering. Add defer or async to them.");

        $images = $xp->query('//img');
        if ($images->length > 0) {
            $unsized = $xp->query('//img[not(@width and @height) and not(contains(@style,"width") and contains(@style,"height")) and not(contains(@style,"aspect-ratio"))]')->length;
            $add('image_size', 'Image dimensions', 2, $unsized === 0 ? self::PASS : self::WARN, $unsized === 0
                ? 'Every image declares its size, so the layout does not jump while loading.'
                : "{$unsized} of {$images->length} images have no width and height attributes. Unless your CSS reserves the space, the page shifts as they load (Core Web Vitals: CLS).");
        }

        $vague = 0;
        $anchors = $xp->query('//a[@href]');
        foreach ($anchors as $a) {
            $text = trim(mb_strtolower($this->clean($a->textContent)), " .…→»>\t");
            $vague += in_array($text, ['click here', 'here', 'read more', 'more', 'learn more', 'link', 'this page'], true) && ! $a->hasAttribute('aria-label') ? 1 : 0;
        }
        if ($anchors->length > 0) {
            $add('link_text', 'Link text', 2, $vague === 0 ? self::PASS : self::WARN, $vague === 0
                ? 'No vague link texts such as "click here".'
                : "{$vague} link(s) say only things like \"click here\" or \"read more\". Describe the page they lead to.");
        }

        $path = (string) parse_url($page->finalUrl, PHP_URL_PATH);
        $query = (string) parse_url($page->finalUrl, PHP_URL_QUERY);
        $problems = array_keys(array_filter([
            'uppercase letters' => $path !== mb_strtolower($path) && ! str_contains($path, '%'),
            'underscores' => str_contains($path, '_'),
            'a very long path' => strlen($path) > 100,
            'many parameters' => substr_count($query, '&') >= 3,
        ]));
        $add('url_structure', 'URL structure', 1, $problems === [] ? self::PASS : self::WARN, $problems === []
            ? 'The address is short and readable.'
            : 'The address has '.implode(' and ', $problems).'. Short lowercase words separated by hyphens work best.');

        $charset = str_contains(strtolower($headers['content-type'] ?? ''), 'charset=')
            || $rawXp->query('//meta[@charset]|//meta[contains(translate(@content,"CHARSET","charset"),"charset=")]')->length > 0;
        $add('charset', 'Character encoding', 1, $charset ? self::PASS : self::WARN, $charset
            ? 'The character encoding is declared.'
            : 'No character encoding declared. Add <meta charset="utf-8"> so text is never garbled.');

        $doctype = (bool) preg_match('/^\s*(?:<!--.*?-->\s*)*<!doctype\s+html/is', substr($rawHtml, 0, 2000));
        $add('doctype', 'HTML doctype', 1, $doctype ? self::PASS : self::WARN, $doctype
            ? 'The page starts with an HTML doctype.'
            : 'No <!doctype html>. Browsers fall back to an old layout mode without it.');
    }

    private function headerNoindex(FetchedPage $page): bool
    {
        // "googlebot: noindex" limits the rule to one bot; "noindex" or "none" alone applies to every crawler.
        return (bool) preg_match('/(^|,)\s*(?:(?:googlebot|bingbot|robots)\s*:\s*)?(noindex|none)\b/i', $page->headers['x-robots-tag'] ?? '');
    }

    /** @return list<string> */
    private function schemaTypes(array $data, int $depth = 0): array
    {
        $types = [];
        foreach ((array) ($data['@type'] ?? []) as $type) {
            if (is_string($type)) {
                $types[] = $this->clean($type);
            }
        }
        foreach ($data['@graph'] ?? (array_is_list($data) ? $data : []) as $item) {
            if (is_array($item) && $depth < 3) {
                array_push($types, ...$this->schemaTypes($item, $depth + 1));
            }
        }

        return $types;
    }

    /** @return array<string, mixed> the rendering note once the page was opened in a browser */
    private function renderedNote(array $rendering, int $rawWords, int $words): array
    {
        return [
            'level' => 'rendered',
            'words' => $rawWords,
            'signals' => $rendering['signals'],
            'message' => "This page is built with JavaScript, so we opened it in a browser. The HTML alone has about {$rawWords} words; the finished page has about {$words}. "
                .'The checks below describe the finished page.',
        ];
    }

    /** Bytes in the declared encoding -> valid UTF-8, so older sites are not reported with garbled titles. */
    private function toUtf8(string $html, string $contentType): string
    {
        $charset = preg_match('/charset=["\']?([A-Za-z0-9_-]+)/i', $contentType, $m)
            || preg_match('/<meta[^>]+charset=["\']?([A-Za-z0-9_-]+)/i', substr($html, 0, 4096), $m) ? strtolower($m[1]) : 'utf-8';
        if (in_array($charset, ['iso-8859-1', 'latin1', 'windows-1252'], true) && ! mb_check_encoding($html, 'UTF-8')) {
            return mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        }
        if (! in_array($charset, ['utf-8', 'utf8'], true) && in_array($charset, array_map('strtolower', mb_list_encodings()), true)) {
            return (string) mb_convert_encoding($html, 'UTF-8', $charset);
        }

        return $html;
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
        $html = str_replace("\0", '', mb_scrub($html, 'UTF-8'));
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

        // Joined with spaces: "<li>Home</li><li>About</li>" is two words, not "HomeAbout".
        $text = '';
        foreach ((new \DOMXPath($dom))->query('.//text()', $clone) as $node) {
            $text .= ' '.$node->nodeValue;
        }

        return count(preg_split('/\s+/u', $this->clean($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** @return array{int, int, list<string>} internal count, external count, unique internal page URLs (at most 300) */
    private function links(\DOMXPath $xp, string $base): array
    {
        $internal = $external = 0;
        $urls = [];
        foreach ($xp->query('//a[@href]') as $a) {
            /** @var \DOMElement $a */
            $href = trim($a->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel|sms|javascript|data|blob):/i', $href)) {
                continue;
            }
            $url = SiteUrl::resolve($href, $base);
            if ($url === null || ! SiteUrl::sameSite($url, $base)) {
                $external++;

                continue;
            }
            $internal++;
            if (count($urls) < 300) {
                $urls[$url] = true;
            }
        }

        return [$internal, $external, array_map('strval', array_keys($urls))];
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
}
