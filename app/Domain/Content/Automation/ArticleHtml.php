<?php

namespace App\Domain\Content\Automation;

use App\Support\Security\FetchFailedException;
use App\Support\Security\HtmlSanitizer;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Str;

/** Turns the model's Markdown into the clean HTML the blog stores, and reads structure back out of it. */
class ArticleHtml
{
    public function __construct(private readonly InternalLinks $links, private readonly SafeFetcher $fetcher) {}

    public static function fromMarkdown(string $markdown): string
    {
        $html = Str::markdown(trim($markdown), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        // The page prints the title as its only H1; images from a model point nowhere.
        $html = preg_replace(['#<(/?)h1\b#i', '#<img\b[^>]*>#i', '#<p>\s*</p>#'], ['<$1h2', '', ''], $html);

        return HtmlSanitizer::sanitize((string) $html);
    }

    /** Plain text; with $sentences every block ends like a sentence, so lists do not read as one long one. */
    public static function text(string $html, bool $sentences = false): string
    {
        $html = (string) preg_replace('#</(?:p|h[1-6]|li|td|th|tr|div|blockquote|pre)>|<br\b[^>]*>#i', $sentences ? '. ' : ' ', $html);
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));

        return $sentences ? (string) preg_replace('/([.!?:])\s*(?:\.\s*)+/u', '$1 ', $text) : $text;
    }

    public static function words(string $html): int
    {
        return count(self::split(self::text($html)));
    }

    /** @return list<string> */
    public static function split(string $text): array
    {
        return preg_split('/[^\p{L}\p{N}\'’\-]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** @return list<array{level: int, text: string}> */
    public static function headings(string $html): array
    {
        preg_match_all('#<h([1-6])\b[^>]*>(.*?)</h\1>#is', $html, $m, PREG_SET_ORDER);

        return array_map(fn ($h) => ['level' => (int) $h[1], 'text' => self::text($h[2])], $m);
    }

    /** @return list<string> */
    public static function hrefs(string $html): array
    {
        preg_match_all('#<a\b[^>]*\bhref="([^"]*)"#i', $html, $m);

        return array_map(fn ($h) => html_entity_decode($h, ENT_QUOTES | ENT_HTML5), $m[1]);
    }

    /**
     * The article cut at its H2 headings; an introduction is the first part and has no heading.
     *
     * @return list<array{heading: ?string, html: string}>
     */
    public static function sections(string $html): array
    {
        $out = [];
        foreach (preg_split('/(?=<h2\b)/i', $html) ?: [] as $part) {
            $part = trim($part);
            if ($part !== '') {
                $out[] = ['heading' => preg_match('/^<h2\b/i', $part) ? self::headings($part)[0]['text'] ?? '' : null, 'html' => $part];
            }
        }

        return $out;
    }

    /**
     * Keep only links that work: internal ones must lead to a published page, external ones must answer.
     * Anything else becomes plain text.
     *
     * @param  list<string>  $trusted  external links known to be right; some sites turn away every automatic check
     * @return array{0: string, 1: list<string>} html and the links that were removed
     */
    public function cleanLinks(string $html, array $trusted = []): array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><!DOCTYPE html><html><body><div id="__root">'.$html.'</div></body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $dom->getElementById('__root');
        if ($root === null) {
            return [$html, []];
        }
        $removed = $seen = [];
        $external = 0;

        /** @var DOMElement $a */
        foreach (iterator_to_array($dom->getElementsByTagName('a')) as $a) {
            $href = trim($a->getAttribute('href'));
            $path = InternalLinks::relative($href);
            if ($path !== null) {
                $ok = $seen[$path] ??= $this->links->exists($path);
                $a->setAttribute('href', $path);
                $a->removeAttribute('target');
            } elseif (preg_match('#^https?://#i', $href)) {
                $ok = $seen[$href] ??= ++$external <= (int) config('blog.quality.max_external_links') && (in_array($href, $trusted, true) || $this->answers($href));
                $a->setAttribute('target', '_blank');
                $a->setAttribute('rel', 'nofollow noopener noreferrer');
            } else {
                $ok = false; // in-page anchors have no target here, mail addresses do not belong in an article
            }
            if (! $ok) {
                $removed[] = $href;
                while ($a->firstChild) {
                    $a->parentNode->insertBefore($a->firstChild, $a);
                }
                $a->parentNode->removeChild($a);
            }
        }
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return [trim($out), array_values(array_unique($removed))];
    }

    private function answers(string $url): bool
    {
        try {
            $this->fetcher->withLimits(totalTimeoutSeconds: 8)->get($url);

            return true;
        } catch (UnsafeUrlException|FetchFailedException) {
            return false; // a source that cannot be confirmed is not cited
        }
    }

    public static function internalLinkCount(string $html): int
    {
        return count(array_unique(array_filter(array_map(InternalLinks::relative(...), self::hrefs($html)))));
    }

    /** Fill up to the configured minimum of internal links with a short reading list of real, related pages. */
    public function ensureInternalLinks(string $html, string $topic, ?int $postId, string $heading): string
    {
        if (self::internalLinkCount($html) >= (int) config('blog.quality.min_internal_links')) {
            return $html;
        }
        $have = array_map(InternalLinks::relative(...), self::hrefs($html));
        $add = array_slice(array_filter($this->links->candidates($topic, $postId), fn ($c) => ! in_array($c['url'], $have, true)), 0, 3);

        return $html.'<h2>'.e($heading).'</h2><ul>'.implode('', array_map(fn ($c) => '<li><a href="'.e($c['url']).'">'.e($c['title']).'</a></li>', $add)).'</ul>';
    }
}
