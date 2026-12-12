<?php

namespace App\Domain\Extraction\Support;

/**
 * Resolves URLs found in a page against the page URL and keeps only absolute http(s) results.
 * javascript:, data:, mailto:, blob: and every other scheme yield null. The result is DATA for display/storage;
 * it is never fetched by the extraction pipeline.
 */
final class UrlResolver
{
    public const MAX_LENGTH = 2048;

    public static function resolve(?string $ref, string $base): ?string
    {
        $ref = trim((string) $ref);
        // Empty, oversized, or containing whitespace/control characters/backslashes: not a usable URL.
        if ($ref === '' || strlen($ref) > self::MAX_LENGTH || preg_match('/[\x00-\x20\x7f\\\\]/', $ref) === 1) {
            return null;
        }

        $b = parse_url($base);
        if ($b === false || ! isset($b['scheme'], $b['host']) || ! in_array(strtolower($b['scheme']), ['http', 'https'], true)) {
            return null;
        }
        $scheme = strtolower($b['scheme']);
        $authority = $b['host'].(isset($b['port']) ? ':'.$b['port'] : '');

        if (preg_match('/^([A-Za-z][A-Za-z0-9+.\-]*):/', $ref, $m) === 1) {
            if (! in_array(strtolower($m[1]), ['http', 'https'], true)) {
                return null;
            }
            $abs = $ref;
        } elseif (str_starts_with($ref, '//')) {
            $abs = $scheme.':'.$ref;
        } elseif (str_starts_with($ref, '#')) {
            return null;
        } else {
            $path = $b['path'] ?? '/';
            if (str_starts_with($ref, '?')) {
                $abs = $scheme.'://'.$authority.$path.$ref;
            } else {
                $merged = str_starts_with($ref, '/') ? $ref : substr($path, 0, (int) strrpos($path, '/') + 1).$ref;
                $rest = '';
                if (($cut = strcspn($merged, '?#')) < strlen($merged)) {
                    $rest = substr($merged, $cut);
                    $merged = substr($merged, 0, $cut);
                }
                $abs = $scheme.'://'.$authority.self::dotSegments($merged).$rest;
            }
        }

        $p = parse_url($abs);
        if ($p === false || ! isset($p['host']) || $p['host'] === '' || isset($p['user']) || isset($p['pass'])) {
            return null;
        }
        $abs = preg_replace('/#.*$/', '', $abs) ?? $abs;

        return strlen($abs) <= self::MAX_LENGTH ? $abs : null;
    }

    private static function dotSegments(string $path): string
    {
        $segments = explode('/', $path);
        $out = [];
        $n = count($segments);
        foreach ($segments as $i => $s) {
            if ($i === 0) {
                continue;
            }
            $last = $i === $n - 1;
            if ($s === '.') {
                $last && $out[] = '';

                continue;
            }
            if ($s === '..') {
                array_pop($out);
                $last && $out[] = '';

                continue;
            }
            $out[] = $s;
        }

        return '/'.implode('/', $out);
    }
}
