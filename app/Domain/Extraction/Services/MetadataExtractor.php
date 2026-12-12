<?php

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Data\ExtractedField;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Support\HtmlLoader;
use App\Domain\Extraction\Support\UrlResolver;
use DOMXPath;

/**
 * Reads metadata out of an HTML string. Nothing is executed or fetched; every value is untrusted DATA.
 *
 * Confidence table (also in docs/EXTRACTION.md):
 *   title            <title> 0.95 | og:title 0.8 | twitter:title 0.7
 *   name             og:site_name 0.9 | JSON-LD name 0.85 | first <title> segment 0.5
 *   description      meta description 0.9 | og:description 0.8 | JSON-LD description 0.7 | twitter:description 0.7
 *   canonical        link rel=canonical 0.9 | og:url 0.6
 *   lang             <html lang> 0.95 | og:locale 0.5
 *   favicon          link rel=icon 0.9 | apple-touch-icon 0.8
 *   logo             JSON-LD logo 0.85 | apple-touch-icon 0.5
 *   og/twitter       og:* 0.9 (twitter:image fallback 0.7, twitter:card 0.9)
 *   social links     JSON-LD sameAs 0.9 | anchor href 0.7
 *   missing          null, source "missing", confidence 0.0
 */
class MetadataExtractor
{
    private const MAX_META = 400;

    private const MAX_LINKS = 400;

    private const MAX_ANCHORS = 3000;

    private const MAX_JSONLD_SCRIPTS = 10;

    private const MAX_JSONLD_BYTES = 200_000;

    private const MAX_SOCIAL = 10;

    /** Highest priority first. */
    private const JSONLD_NAME_TYPES = ['SoftwareApplication', 'WebApplication', 'MobileApplication', 'Organization', 'Corporation', 'Product', 'WebSite'];

    private const SOCIAL_HOSTS = [
        'twitter' => ['twitter.com', 'x.com'],
        'linkedin' => ['linkedin.com'],
        'github' => ['github.com'],
        'facebook' => ['facebook.com', 'fb.com'],
        'instagram' => ['instagram.com'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'discord' => ['discord.gg', 'discord.com'],
        'producthunt' => ['producthunt.com'],
        'mastodon' => ['mastodon.social', 'mastodon.online', 'fosstodon.org', 'hachyderm.io', 'mstdn.social', 'mas.to'],
    ];

    /** Share/intent endpoints are not profiles. */
    private const SOCIAL_SHARE_PATTERN = '#/(intent|share|sharer|sharer\.php|dialog|plugins)(/|\.php|$|\?)|/share\?#i';

    public function extract(string $html, string $finalUrl): ExtractedMetadata
    {
        $crawler = HtmlLoader::parse($html);
        $node = $crawler?->getNode(0);
        if ($node === null || $node->ownerDocument === null) {
            return ExtractedMetadata::empty();
        }
        $xp = new DOMXPath($node->ownerDocument);

        $meta = $this->metaMap($xp);
        $links = $this->linkMap($xp);
        $jsonLd = $this->jsonLd($xp);

        $titleText = $this->clean($this->text($xp->query('//title')?->item(0)?->textContent));
        $ogTitle = $this->field($this->clean($meta['og:title'] ?? null), 'og:title', 0.9);
        $ogDescription = $this->field($this->clean($meta['og:description'] ?? null), 'og:description', 0.9);

        $ldNode = $this->preferredLdNode($jsonLd);

        $title = $this->firstPresent([
            $this->field($titleText, 'title', 0.95),
            $this->field($this->clean($meta['og:title'] ?? null), 'og:title', 0.8),
            $this->field($this->clean($meta['twitter:title'] ?? null), 'twitter:title', 0.7),
        ]);

        $name = $this->firstPresent([
            $this->field($this->clean($meta['og:site_name'] ?? null), 'og:site_name', 0.9),
            $this->field($this->clean($ldNode['name'] ?? null), 'jsonld:name', 0.85),
            $this->field($this->titleSegment($titleText), 'title:segment', 0.5),
        ]);

        $description = $this->firstPresent([
            $this->field($this->clean($meta['description'] ?? null), 'meta:description', 0.9),
            $this->field($this->clean($meta['og:description'] ?? null), 'og:description', 0.8),
            $this->field($this->clean($ldNode['description'] ?? null), 'jsonld:description', 0.7),
            $this->field($this->clean($meta['twitter:description'] ?? null), 'twitter:description', 0.7),
        ]);

        $canonical = $this->firstPresent([
            $this->field(UrlResolver::resolve($links['canonical'][0] ?? null, $finalUrl), 'link:canonical', 0.9),
            $this->field(UrlResolver::resolve($meta['og:url'] ?? null, $finalUrl), 'og:url', 0.6),
        ]);

        $htmlLang = $this->clean($xp->query('//html')?->item(0)?->attributes?->getNamedItem('lang')?->nodeValue);
        $lang = $this->firstPresent([
            $this->field($htmlLang !== null && preg_match('/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/', $htmlLang) === 1 ? $htmlLang : null, 'html:lang', 0.95),
            $this->field($this->clean($meta['og:locale'] ?? null), 'og:locale', 0.5),
        ]);

        $favicon = $this->firstPresent([
            $this->field($this->firstUrl($links['icon'] ?? [], $finalUrl), 'link:icon', 0.9),
            $this->field($this->firstUrl($links['apple-touch-icon'] ?? [], $finalUrl), 'link:apple-touch-icon', 0.8),
        ]);

        $logo = $this->firstPresent([
            $this->field($this->ldLogo($jsonLd, $finalUrl), 'jsonld:logo', 0.85),
            $this->field($this->firstUrl($links['apple-touch-icon'] ?? [], $finalUrl), 'link:apple-touch-icon', 0.5),
        ]);

        $ogImage = $this->firstPresent([
            $this->field(UrlResolver::resolve($meta['og:image'] ?? ($meta['og:image:url'] ?? null), $finalUrl), 'og:image', 0.9),
            $this->field(UrlResolver::resolve($meta['twitter:image'] ?? null, $finalUrl), 'twitter:image', 0.7),
        ]);

        return new ExtractedMetadata(
            title: $title,
            name: $name,
            description: $description,
            canonical: $canonical,
            lang: $lang,
            favicon: $favicon,
            logo: $logo,
            ogTitle: $ogTitle,
            ogDescription: $ogDescription,
            ogImage: $ogImage,
            ogType: $this->field($this->clean($meta['og:type'] ?? null), 'og:type', 0.9),
            twitterCard: $this->field($this->clean($meta['twitter:card'] ?? null), 'twitter:card', 0.9),
            jsonLd: $jsonLd,
            socialLinks: $this->socialLinks($xp, $jsonLd, $finalUrl),
        );
    }

    /** @return array<string, string> first value per lowercased name/property */
    private function metaMap(DOMXPath $xp): array
    {
        $map = [];
        $i = 0;
        foreach ($xp->query('//meta') ?: [] as $el) {
            if (++$i > self::MAX_META) {
                break;
            }
            $key = strtolower(trim($el->getAttribute('property') ?: $el->getAttribute('name')));
            $content = $el->getAttribute('content');
            if ($key !== '' && $content !== '' && ! isset($map[$key])) {
                $map[$key] = $content;
            }
        }

        return $map;
    }

    /** @return array<string, list<string>> rel token => hrefs ('icon' covers "shortcut icon") */
    private function linkMap(DOMXPath $xp): array
    {
        $map = [];
        $i = 0;
        foreach ($xp->query('//link[@href]') ?: [] as $el) {
            if (++$i > self::MAX_LINKS) {
                break;
            }
            $rels = preg_split('/\s+/', strtolower(trim($el->getAttribute('rel')))) ?: [];
            foreach (array_unique($rels) as $rel) {
                if (in_array($rel, ['icon', 'apple-touch-icon', 'apple-touch-icon-precomposed', 'canonical'], true)) {
                    $map[$rel === 'apple-touch-icon-precomposed' ? 'apple-touch-icon' : $rel][] = $el->getAttribute('href');
                }
            }
        }

        return $map;
    }

    /**
     * Parse application/ld+json safely: malformed JSON is ignored, @graph and arrays are flattened, and each node
     * is reduced to a few scalar fields.
     *
     * @return list<array<string, mixed>>
     */
    private function jsonLd(DOMXPath $xp): array
    {
        $nodes = [];
        $scripts = 0;
        foreach ($xp->query("//script[translate(@type,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='application/ld+json']") ?: [] as $el) {
            if (++$scripts > self::MAX_JSONLD_SCRIPTS) {
                break;
            }
            $raw = $el->textContent;
            if (strlen($raw) > self::MAX_JSONLD_BYTES) {
                continue;
            }
            $data = json_decode(trim($raw), true, 32);
            if (! is_array($data)) {
                continue;
            }
            foreach ($this->flattenLd($data, 0) as $n) {
                $nodes[] = $this->reduceLd($n);
                if (count($nodes) >= 50) {
                    break 2;
                }
            }
        }

        return array_values(array_filter($nodes, fn ($n) => $n['types'] !== []));
    }

    /** @return list<array<string, mixed>> */
    private function flattenLd(array $data, int $depth): array
    {
        if ($depth > 3) {
            return [];
        }
        if (array_is_list($data)) {
            $out = [];
            foreach ($data as $item) {
                if (is_array($item)) {
                    array_push($out, ...$this->flattenLd($item, $depth + 1));
                }
            }

            return $out;
        }
        $out = [];
        if (isset($data['@graph']) && is_array($data['@graph'])) {
            array_push($out, ...$this->flattenLd($data['@graph'], $depth + 1));
        }
        if (isset($data['@type'])) {
            $out[] = $data;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function reduceLd(array $n): array
    {
        $types = array_values(array_filter(array_map(fn ($t) => is_string($t) ? $t : null, (array) ($n['@type'] ?? []))));
        $logo = $n['logo'] ?? $n['image'] ?? null;
        if (is_array($logo)) {
            $logo = $logo['url'] ?? ($logo['contentUrl'] ?? null);
        }
        $sameAs = array_values(array_filter((array) ($n['sameAs'] ?? []), 'is_string'));

        return [
            'types' => $types,
            'name' => is_string($n['name'] ?? null) ? $n['name'] : null,
            'description' => is_string($n['description'] ?? null) ? $n['description'] : null,
            'url' => is_string($n['url'] ?? null) ? $n['url'] : null,
            'logo' => is_string($logo) ? $logo : null,
            'sameAs' => array_slice($sameAs, 0, 30),
        ];
    }

    /** @param list<array<string, mixed>> $ld */
    private function preferredLdNode(array $ld): array
    {
        foreach (self::JSONLD_NAME_TYPES as $type) {
            foreach ($ld as $n) {
                if (in_array($type, $n['types'], true) && is_string($n['name']) && trim($n['name']) !== '') {
                    return $n;
                }
            }
        }

        return [];
    }

    /** @param list<array<string, mixed>> $ld */
    private function ldLogo(array $ld, string $base): ?string
    {
        foreach ($ld as $n) {
            if (is_string($n['logo'] ?? null) && ($url = UrlResolver::resolve($n['logo'], $base)) !== null) {
                return $url;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $ld
     * @return list<array{platform: string, url: string, source: string, confidence: float}>
     */
    private function socialLinks(DOMXPath $xp, array $ld, string $base): array
    {
        $found = [];
        $seen = [];
        $add = function (?string $href, string $source, float $conf) use (&$found, &$seen, $base): void {
            $url = UrlResolver::resolve($href, $base);
            if ($url === null || count($found) >= self::MAX_SOCIAL) {
                return;
            }
            $platform = $this->platformOf($url);
            if ($platform === null) {
                return;
            }
            $key = $this->socialKey($url);
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $found[] = ['platform' => $platform, 'url' => $url, 'source' => $source, 'confidence' => $conf];
        };

        foreach ($ld as $n) {
            foreach ($n['sameAs'] as $href) {
                $add($href, 'jsonld:sameAs', 0.9);
            }
        }
        $i = 0;
        foreach ($xp->query('//a[@href]') ?: [] as $a) {
            if (++$i > self::MAX_ANCHORS || count($found) >= self::MAX_SOCIAL) {
                break;
            }
            $add($a->getAttribute('href'), 'link:anchor', 0.7);
        }

        return $found;
    }

    private function platformOf(string $url): ?string
    {
        $p = parse_url($url);
        $host = strtolower((string) ($p['host'] ?? ''));
        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        $path = (string) ($p['path'] ?? '');
        if ($host === '' || trim($path, '/') === '' && $host !== 'discord.gg') {
            return null; // bare host: not a profile
        }
        if (preg_match(self::SOCIAL_SHARE_PATTERN, $path.(isset($p['query']) ? '?'.$p['query'] : '')) === 1) {
            return null;
        }
        foreach (self::SOCIAL_HOSTS as $platform => $hosts) {
            foreach ($hosts as $h) {
                if ($host === $h || str_ends_with($host, '.'.$h)) {
                    return $platform;
                }
            }
        }

        return null;
    }

    private function socialKey(string $url): string
    {
        $p = parse_url($url);
        $host = strtolower((string) ($p['host'] ?? ''));
        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        $host = $host === 'x.com' ? 'twitter.com' : $host;

        return $host.rtrim(strtolower((string) ($p['path'] ?? '')), '/');
    }

    /** @param list<string> $hrefs */
    private function firstUrl(array $hrefs, string $base): ?string
    {
        foreach ($hrefs as $href) {
            if (($u = UrlResolver::resolve($href, $base)) !== null) {
                return $u;
            }
        }

        return null;
    }

    private function titleSegment(?string $title): ?string
    {
        if ($title === null) {
            return null;
        }
        $parts = preg_split('/\s+[|\x{2013}\x{2014}\-:·•]\s+/u', $title, 2);
        $first = $this->clean($parts[0] ?? null);

        return $first !== null && mb_strlen($first) <= 80 ? $first : null;
    }

    private function field(?string $value, string $source, float $confidence): ExtractedField
    {
        return $value === null || $value === '' ? ExtractedField::missing() : new ExtractedField($value, $source, $confidence);
    }

    /** @param list<ExtractedField> $candidates */
    private function firstPresent(array $candidates): ExtractedField
    {
        foreach ($candidates as $c) {
            if ($c->isPresent()) {
                return $c;
            }
        }

        return ExtractedField::missing();
    }

    private function text(mixed $v): ?string
    {
        return is_string($v) ? $v : null;
    }

    /** Strip tags and control characters, collapse whitespace, cap length; null when nothing is left. */
    private function clean(mixed $v): ?string
    {
        if (! is_string($v)) {
            return null;
        }
        $v = strip_tags($v);
        $v = preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $v) ?? '';
        $v = trim($v);

        return $v === '' ? null : mb_substr($v, 0, 500);
    }
}
