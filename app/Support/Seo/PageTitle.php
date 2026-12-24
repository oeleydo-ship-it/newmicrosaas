<?php

namespace App\Support\Seo;

/**
 * Length rules for <title> text. Search results show about 60 characters, and a bare name says little.
 * Controllers put the result in `seo.title`; the page passes that same string to <Head title>, and both sides then
 * add the site name when it fits (SeoMeta::withSiteName and lib/siteTitle.ts). Titles written by an admin skip fit().
 */
final class PageTitle
{
    public const MIN = 30;

    public const MAX = 60;

    /** Words that cannot end a shortened title. */
    private const DANGLING = 'a|an|the|and|or|but|nor|of|for|to|in|on|at|by|from|with|without|into|that|which|who|whose|your|our|their|its|his|her|my|is|are|as|vs|via|every|each|you|it|when|while|where|than|so|if|how|what|why|free';

    /** Shorten to at most $max characters: at the end of a clause when that keeps $min characters, else between words with "…". */
    public static function fit(string $text, int $max = self::MAX, int $min = self::MIN): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        // One extra character, so a word or clause that ends exactly at the limit still counts.
        $window = mb_substr($text, 0, $max + 1);
        $cut = null;
        if (preg_match_all('/[,;:.!?](?=\s)|\s(?=[—–|(-])/u', $window, $m, PREG_OFFSET_CAPTURE)) {
            $cut = mb_strlen(substr($window, 0, (int) end($m[0])[1]));
        }
        if ($cut !== null && $cut >= $min) {
            return self::tidy(mb_substr($text, 0, $cut));
        }

        return self::tidy(mb_substr($text, 0, mb_strrpos(mb_substr($text, 0, $max), ' ') ?: $max - 1)).'…';
    }

    /** "Name — detail", with the detail shortened to the space that is left. */
    public static function describe(string $name, ?string $detail): string
    {
        $name = self::fit($name);
        $detail = rtrim(trim((string) $detail), '.');
        if ($detail === '') {
            return $name;
        }
        if (preg_match('/^'.preg_quote($name, '/').'\b/iu', $detail)) {
            return self::fit($detail);
        }

        $space = self::MAX - mb_strlen($name) - 3;

        return $space < 12 ? $name : $name.' — '.self::fit($detail, $space, max(12, self::MIN - mb_strlen($name) - 3));
    }

    /** Adds the detail only when the title stays shorter than MIN with the site name behind it. */
    public static function extend(string $title, ?string $detail): string
    {
        $full = SeoMeta::withSiteName($title, app(SeoMeta::class)->defaults()['site_name']);

        return mb_strlen($full) >= self::MIN ? $title : self::describe($title, $detail);
    }

    /**
     * Title for editorial content: the admin's own SEO title as written, else the headline shortened to fit. An SEO
     * title that only repeats (the start of) the headline was filled in automatically and is fitted too.
     */
    public static function editorial(?string $metaTitle, string $headline): string
    {
        $metaTitle = trim((string) $metaTitle);

        return $metaTitle === '' || str_starts_with($headline, $metaTitle) ? self::fit($headline) : $metaTitle;
    }

    /** Drops what a cut leaves behind: an unclosed bracket, joining words and punctuation at the end. */
    private static function tidy(string $text): string
    {
        if (substr_count($text, '(') > substr_count($text, ')')) {
            $text = mb_substr($text, 0, (int) mb_strrpos($text, '('));
        }
        do {
            $before = $text;
            $text = preg_replace('/[\s,;:.&+|(\/—–-]+$/u', '', $text) ?? $text;
            $text = preg_replace('/\s(?:'.self::DANGLING.')$/iu', '', $text) ?? $text;
        } while ($text !== $before);

        return $text;
    }
}
