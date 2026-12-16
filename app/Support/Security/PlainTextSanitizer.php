<?php

namespace App\Support\Security;

/**
 * Strips script/style blocks and HTML tags from untrusted user or AI-extracted text.
 */
final class PlainTextSanitizer
{
    public static function clean(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $stripped = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $text) ?? $text;
        $stripped = strip_tags($stripped);
        $stripped = trim(preg_replace("/[ \t]+/", ' ', $stripped) ?? $stripped);

        return $stripped === '' ? null : $stripped;
    }
}
