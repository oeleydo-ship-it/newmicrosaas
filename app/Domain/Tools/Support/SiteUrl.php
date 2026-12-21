<?php

namespace App\Domain\Tools\Support;

/**
 * Small URL helpers for the SEO tools. Nothing here makes a URL safe to fetch: SafeFetcher validates every address
 * again before connecting.
 */
final class SiteUrl
{
    /** An http(s) href as written on $base, made absolute, without its fragment. Null when it is not a web address. */
    public static function resolve(string $href, string $base): ?string
    {
        $href = trim((string) preg_replace('/#.*$/s', '', trim($href)));
        $b = parse_url($base);
        if ($b === false || ! isset($b['host']) || preg_match('/[\x00-\x20\x7f\\\\]/', $href)) {
            return null;
        }
        $scheme = strtolower($b['scheme'] ?? 'https');
        $origin = $scheme.'://'.strtolower($b['host']).(isset($b['port']) ? ':'.$b['port'] : '');
        $path = $b['path'] ?? '/';

        if ($href === '') {
            return $origin.$path.(isset($b['query']) ? '?'.$b['query'] : '');
        }
        if (preg_match('#^https?://#i', $href)) {
            $p = parse_url($href);
            if ($p === false || ! isset($p['host'])) {
                return null;
            }

            return strtolower($p['scheme']).'://'.strtolower($p['host']).(isset($p['port']) ? ':'.$p['port'] : '')
                .self::cleanPath($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '');
        }
        if (str_starts_with($href, '//')) {
            return self::resolve($scheme.':'.$href, $base);
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return null;
        }
        if (str_starts_with($href, '?')) {
            return $origin.$path.$href;
        }

        [$rel, $query] = array_pad(explode('?', $href, 2), 2, null);
        $full = str_starts_with($rel, '/') ? $rel : substr($path, 0, (int) strrpos($path, '/') + 1).$rel;

        return $origin.self::cleanPath($full).($query !== null ? '?'.$query : '');
    }

    /** Same website: identical host, with "www." ignored. */
    public static function sameSite(string $a, string $b): bool
    {
        $ha = self::host($a);

        return $ha !== '' && $ha === self::host($b);
    }

    /** Same page: scheme, "www.", a trailing slash and the fragment are ignored; the path and query are not. */
    public static function sameAddress(string $a, string $b): bool
    {
        return self::sameSite($a, $b) && self::pathKey($a) === self::pathKey($b);
    }

    /** Path plus query, the way robots.txt rules match it. */
    public static function pathAndQuery(string $url): string
    {
        $q = parse_url($url, PHP_URL_QUERY);

        return ((string) parse_url($url, PHP_URL_PATH) ?: '/').(is_string($q) && $q !== '' ? '?'.$q : '');
    }

    public static function origin(string $url): string
    {
        $p = parse_url($url) ?: [];

        return ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '');
    }

    private static function host(string $url): string
    {
        return (string) preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    }

    private static function pathKey(string $url): string
    {
        [$path, $query] = array_pad(explode('?', self::pathAndQuery($url), 2), 2, '');

        return rawurldecode(rtrim($path, '/')).'?'.$query;
    }

    private static function cleanPath(string $path): string
    {
        $out = [];
        $segments = explode('/', ltrim($path, '/'));
        foreach ($segments as $i => $segment) {
            if ($segment === '..') {
                array_pop($out);
            } elseif ($segment !== '.') {
                $out[] = $segment;

                continue;
            }
            if ($i === count($segments) - 1) {
                $out[] = '';
            }
        }

        return '/'.implode('/', $out);
    }
}
