<?php

namespace App\Support\Seo;

use Illuminate\Support\Str;

/** Slugs for new pages: whole words only and short enough for search engines. Existing addresses never change. */
final class ShortSlug
{
    public const MAX = 60;

    public static function from(string $text, string $fallback, int $max = self::MAX): string
    {
        $slug = Str::slug($text) ?: $fallback;
        if (strlen($slug) <= $max) {
            return $slug;
        }
        $cut = substr($slug, 0, $max + 1);

        return rtrim(substr($cut, 0, strrpos($cut, '-') ?: $max), '-');
    }

    /** With a random ending (kept inside the limit) for content whose titles often repeat. */
    public static function random(string $text, string $fallback): string
    {
        return self::from($text, $fallback, self::MAX - 7).'-'.Str::lower(Str::random(6));
    }
}
