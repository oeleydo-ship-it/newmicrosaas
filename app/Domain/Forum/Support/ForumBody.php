<?php

namespace App\Domain\Forum\Support;

use App\Support\Security\HtmlSanitizer;
use DOMDocument;
use DOMElement;

/**
 * Forum post bodies are rich text (HTML from the editor). Older posts are plain text.
 *
 * On top of the shared HtmlSanitizer allowlist, forum bodies only keep images that were
 * uploaded to this site (no hotlinked tracking pixels), and every link is marked
 * nofollow/ugc and opens in a new tab.
 */
final class ForumBody
{
    /** Images uploaded through /forum/upload-image. */
    public const UPLOAD_PATTERN = '#^/media/forum/img-[a-f0-9]{16}\.(png|jpg|webp|gif)$#';

    private const BLOCK_TAGS = 'p|div|h[1-6]|li|blockquote|pre|figure|figcaption|tr|br|hr';

    public static function isUploadedImage(?string $url): bool
    {
        return is_string($url) && preg_match(self::UPLOAD_PATTERN, $url) === 1;
    }

    /** Clean editor HTML for storage. Plain text input becomes escaped paragraphs. */
    public static function sanitize(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            return '';
        }

        if (! HtmlSanitizer::looksLikeHtml($input)) {
            return self::plainToHtml($input);
        }

        $clean = HtmlSanitizer::sanitize($input);
        if ($clean === '') {
            return '';
        }

        $prev = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->loadHTML(
                '<?xml encoding="utf-8" ?><!DOCTYPE html><html><body><div id="__root">'.$clean.'</div></body></html>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            );
            $root = $dom->getElementById('__root');
            if (! $root instanceof DOMElement) {
                return $clean;
            }

            foreach (iterator_to_array($root->getElementsByTagName('img')) as $img) {
                /** @var DOMElement $img */
                if (! self::isUploadedImage($img->getAttribute('src'))) {
                    $img->parentNode?->removeChild($img);
                }
            }

            foreach (iterator_to_array($root->getElementsByTagName('a')) as $a) {
                /** @var DOMElement $a */
                if ($a->getAttribute('href') === '') {
                    // Unwrap links whose href the sanitizer removed.
                    while ($a->firstChild) {
                        $a->parentNode?->insertBefore($a->firstChild, $a);
                    }
                    $a->parentNode?->removeChild($a);

                    continue;
                }
                $a->setAttribute('target', '_blank');
                $a->setAttribute('rel', 'nofollow ugc noopener noreferrer');
            }

            // Drop figures left empty after removing foreign images.
            foreach (iterator_to_array($root->getElementsByTagName('figure')) as $figure) {
                /** @var DOMElement $figure */
                if ($figure->getElementsByTagName('img')->length === 0) {
                    $figure->parentNode?->removeChild($figure);
                }
            }

            $out = '';
            foreach ($root->childNodes as $child) {
                $out .= $dom->saveHTML($child);
            }

            return trim($out);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    /** Safe HTML for display, whether the stored body is rich text or a legacy plain-text post. */
    public static function toHtml(string $stored): string
    {
        return self::sanitize($stored);
    }

    /** Readable text for excerpts, search snippets, spam checks and length limits. */
    public static function plainText(string $body): string
    {
        if (! HtmlSanitizer::looksLikeHtml($body)) {
            return trim(preg_replace('/\s+/u', ' ', $body) ?? '');
        }

        // Put a space where block elements end so paragraphs don't run together.
        $spaced = preg_replace('#<(/?)('.self::BLOCK_TAGS.')\b[^>]*>#i', ' ', $body) ?? $body;
        $text = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /** True when the body links anywhere other than this site (relative links and same-host links are fine). */
    public static function hasExternalLinks(string $html): bool
    {
        if (! preg_match_all('#<a\b[^>]*\bhref="([^"]*)"#i', $html, $m)) {
            return false;
        }
        $ownHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        foreach ($m[1] as $href) {
            $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (str_starts_with($href, '/') && ! str_starts_with($href, '//')) {
                continue;
            }
            if (str_starts_with($href, '#')) {
                continue;
            }
            $host = strtolower((string) parse_url($href, PHP_URL_HOST));
            if ($host === '' || $host !== $ownHost) {
                return true;
            }
        }

        return false;
    }

    /** First image uploaded into the body, used as the feed thumbnail when there is no cover image. */
    public static function firstImage(string $body): ?string
    {
        if (preg_match_all('#<img\b[^>]*\bsrc="([^"]+)"#i', $body, $m)) {
            foreach ($m[1] as $src) {
                $src = html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (self::isUploadedImage($src)) {
                    return $src;
                }
            }
        }

        return null;
    }

    private static function plainToHtml(string $text): string
    {
        $paragraphs = preg_split('/\R{2,}/u', str_replace("\r\n", "\n", $text)) ?: [];
        $html = [];
        foreach ($paragraphs as $p) {
            $p = trim($p);
            if ($p !== '') {
                $html[] = '<p>'.nl2br(e($p), false).'</p>';
            }
        }

        return implode("\n", $html);
    }
}
