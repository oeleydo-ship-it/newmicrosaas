<?php

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Data\ExtractedContent;
use App\Domain\Extraction\Support\HtmlLoader;
use DOMDocument;
use DOMNode;
use DOMXPath;

/**
 * Extracts the human-visible content of a page for the AI step. Nothing is inferred: pricing snippets are only
 * lines that literally mention a price, "free" or a billing period; features are only list items.
 */
class ContentExtractor
{
    public const MAX_TEXT_CHARS = 8000;

    private const MAX_HEADINGS = 20;

    private const MAX_PRICING = 10;

    private const MAX_FEATURES = 15;

    private const MAX_BLOCKS = 20000;

    private const NOISE = '//script|//style|//noscript|//template|//svg|//iframe|//object|//embed|//head|//comment()|//select|//option|//textarea'
        .'|//*[@hidden]|//*[@aria-hidden="true"]|//input[@type="hidden"]'
        .'|//*[contains(translate(@style," ",""),"display:none")]|//*[contains(translate(@style," ",""),"visibility:hidden")]';

    private const BLOCKS = '//p|//div|//li|//ul|//ol|//h1|//h2|//h3|//h4|//h5|//h6|//br|//tr|//section|//article|//header|//footer|//nav|//main|//aside|//dd|//dt|//blockquote|//pre|//table|//form|//figure|//figcaption';

    /** Explicit evidence only: a currency amount, a free plan/tier/trial, a billing period, or a sales/starting-at cue. */
    private const PRICING_PATTERN = '/[$€£¥₹]\s?\d|\d\s?(?:usd|eur|gbp)\b|\bfree\s+(?:plan|tier|trial)\b|\bforever\s+free\b|\bfree\s+forever\b|\bfreemium\b|\bper\s+(?:month|year|user|seat|mo)\b|\/\s?(?:mo|month|yr|year|user|seat)\b|\bcontact\s+sales\b|\bstarting\s+at\b/iu';

    public function extract(string $html): ExtractedContent
    {
        $crawler = HtmlLoader::parse($html);
        $node = $crawler?->getNode(0);
        $doc = $node?->ownerDocument;
        if (! $doc instanceof DOMDocument) {
            return new ExtractedContent;
        }
        $xp = new DOMXPath($doc);

        foreach (iterator_to_array($xp->query(self::NOISE) ?: []) as $n) {
            $n->parentNode?->removeChild($n);
        }

        $mainHeading = null;
        foreach ($xp->query('//h1') ?: [] as $h) {
            if (($t = $this->collapse($h->textContent)) !== '') {
                $mainHeading = mb_substr($t, 0, 200);
                break;
            }
        }

        $headings = [];
        foreach ($xp->query('//h2|//h3') ?: [] as $h) {
            $t = mb_substr($this->collapse($h->textContent), 0, 200);
            if ($t !== '' && ! in_array($t, $headings, true)) {
                $headings[] = $t;
            }
            if (count($headings) >= self::MAX_HEADINGS) {
                break;
            }
        }

        $features = [];
        foreach ($xp->query('//li[not(ancestor::nav or ancestor::footer or ancestor::header)]') ?: [] as $li) {
            $t = $this->collapse($li->textContent);
            $len = mb_strlen($t);
            if ($len >= 15 && $len <= 140 && ! in_array($t, $features, true)) {
                $features[] = $t;
            }
            if (count($features) >= self::MAX_FEATURES) {
                break;
            }
        }

        // Newlines between block elements so "lines" mean something.
        $i = 0;
        foreach (iterator_to_array($xp->query(self::BLOCKS) ?: []) as $b) {
            if (++$i > self::MAX_BLOCKS) {
                break;
            }
            $b->parentNode?->insertBefore($doc->createTextNode("\n"), $b);
            $b->parentNode?->insertBefore($doc->createTextNode("\n"), $b->nextSibling);
        }

        $body = $xp->query('//body')?->item(0) ?? $doc->documentElement;
        $lines = $this->lines($body);

        // Pricing evidence must come from page content, not navigation chrome ("Pricing" links, footer blurbs).
        $pricingLines = $lines;
        if ($body !== null) {
            $clone = $body->cloneNode(true);
            foreach (iterator_to_array($xp->query('.//nav|.//header|.//footer', $clone) ?: []) as $n) {
                $n->parentNode?->removeChild($n);
            }
            $pricingLines = $this->lines($clone);
        }

        $pricing = [];
        foreach ($pricingLines as $line) {
            if (mb_strlen($line) <= 200 && preg_match(self::PRICING_PATTERN, $line) === 1 && ! in_array($line, $pricing, true)) {
                $pricing[] = $line;
                if (count($pricing) >= self::MAX_PRICING) {
                    break;
                }
            }
        }

        return new ExtractedContent($mainHeading, $headings, mb_substr(implode("\n", $lines), 0, self::MAX_TEXT_CHARS), $pricing, $features);
    }

    /** @return list<string> */
    private function lines(?DOMNode $body): array
    {
        if ($body === null) {
            return [];
        }
        $out = [];
        $prev = null;
        $chars = 0;
        foreach (preg_split('/\n+/', $body->textContent) ?: [] as $raw) {
            $line = $this->collapse($raw);
            if ($line === '' || $line === $prev) {
                continue;
            }
            $out[] = $line;
            $prev = $line;
            $chars += mb_strlen($line) + 1;
            if ($chars > self::MAX_TEXT_CHARS * 3) {
                break; // pricing detection may look a little beyond the excerpt, never unbounded
            }
        }

        return $out;
    }

    private function collapse(string $s): string
    {
        return trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $s) ?? '');
    }
}
