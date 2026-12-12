<?php

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Data\ExtractedContent;
use App\Domain\Extraction\Data\ExtractedMetadata;

/**
 * Last stop before website text reaches the model. Removes what the model never needs and what could be abused:
 * delimiter sequences (so the content cannot close the data block), HTML, control characters, e-mail addresses,
 * phone-like digit runs, and query strings / fragments of URLs (tokens often live there).
 */
class AiInputSanitizer
{
    public const OPEN = '<<<WEBSITE_CONTENT';

    public const CLOSE = 'WEBSITE_CONTENT>>>';

    public function content(ExtractedContent $c): ExtractedContent
    {
        return $c->map(fn (string $s): string => $this->text($s));
    }

    public function metadata(ExtractedMetadata $m): ExtractedMetadata
    {
        return $m->sanitizedForAi(fn (string $s): string => $this->text($s), fn (string $s): ?string => $this->url($s));
    }

    public function text(string $s): string
    {
        $s = strip_tags($s);
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s) ?? '';
        $s = $this->neutralizeDelimiters($s);
        $s = preg_replace('~(https?://[^\s?#<>"\']+)[?#][^\s<>"\']*~i', '$1', $s) ?? $s;
        $s = preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)+/', '[email]', $s) ?? $s;
        $s = preg_replace_callback('/(?<![\w.])\+?\d[\d\s().\-]{6,}\d(?![\w])/', function (array $m): string {
            $digits = preg_match_all('/\d/', $m[0]);
            $isDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $m[0]) === 1;

            return $digits >= 7 && ! $isDate ? '[number]' : $m[0];
        }, $s) ?? $s;

        return $s;
    }

    public function url(string $s): ?string
    {
        $s = preg_replace('/[?#].*$/s', '', $s) ?? $s;

        return $this->neutralizeDelimiters($s);
    }

    /** Make the data-block markers impossible to reproduce, whatever surrounds them. */
    public function neutralizeDelimiters(string $s): string
    {
        $s = preg_replace('/WEBSITE[\s_\-]*CONTENT/i', 'WEBSITE-TEXT', $s) ?? $s;
        $s = preg_replace('/<{3,}/', '<<', $s) ?? $s;

        return preg_replace('/>{3,}/', '>>', $s) ?? $s;
    }
}
