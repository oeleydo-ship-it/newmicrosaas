<?php

namespace App\Domain\Extraction\Support;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Turns an untrusted response body into a DOM we can query. Never executes anything: no JS, no external entities,
 * no network (libxml is only handed a string).
 */
final class HtmlLoader
{
    /** Bytes of markup we are willing to parse; anything beyond is ignored. */
    public const MAX_BYTES = 1_500_000;

    public static function parse(string $html): ?Crawler
    {
        $html = self::toUtf8($html);
        if (trim($html) === '' || ! str_contains($html, '<')) {
            return null;
        }
        $crawler = new Crawler;
        try {
            $crawler->addHtmlContent($html, 'UTF-8');
        } catch (\Throwable) {
            return null;
        }

        return $crawler->count() > 0 ? $crawler : null;
    }

    /** Detect the declared charset, convert to UTF-8 and drop whatever is still invalid or a control character. */
    public static function toUtf8(string $html): string
    {
        if ($html === '') {
            return '';
        }
        if (strlen($html) > self::MAX_BYTES) {
            $html = substr($html, 0, self::MAX_BYTES);
        }

        if (str_starts_with($html, "\xEF\xBB\xBF")) {
            $html = substr($html, 3);
        } elseif (str_starts_with($html, "\xFF\xFE") || str_starts_with($html, "\xFE\xFF")) {
            $html = self::convert($html, str_starts_with($html, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE') ?? '';
        } else {
            $charset = null;
            if (preg_match('/<meta[^>]+charset\s*=\s*["\']?\s*([A-Za-z0-9_\-:.]+)/i', substr($html, 0, 4096), $m) === 1) {
                $charset = strtoupper($m[1]);
            }
            if ($charset !== null && ! in_array($charset, ['UTF-8', 'UTF8'], true)) {
                $html = self::convert($html, $charset) ?? $html;
            }
        }

        $html = self::scrub($html);
        // The bytes are UTF-8 now: make any charset declaration say so, or libxml would decode them a second time.
        $html = preg_replace('/(<meta\b[^>]*?charset\s*=\s*["\']?\s*)[A-Za-z0-9_\-:.]+/i', '${1}utf-8', $html, 1) ?? $html;

        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $html) ?? '';
    }

    private static function convert(string $s, string $from): ?string
    {
        try {
            $out = mb_convert_encoding($s, 'UTF-8', $from);

            return is_string($out) ? $out : null;
        } catch (\Throwable) {
            return null; // unknown charset name
        }
    }

    /** Remove byte sequences that are not valid UTF-8 (instead of replacing them with "?"). */
    private static function scrub(string $s): string
    {
        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }
        $prev = mb_substitute_character();
        mb_substitute_character('none');
        try {
            $out = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        } finally {
            mb_substitute_character($prev);
        }

        return is_string($out) ? $out : '';
    }
}
