<?php

namespace App\Support\Security;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allowlist HTML sanitizer for rich-text blog & CMS content.
 * Strips scripts, iframes, event handlers, and unsafe URI schemes while preserving
 * clean editorial markup (headings, lists, links, images, blockquotes, code, tables).
 */
final class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'del', 'mark', 'sub', 'sup',
        'ul', 'ol', 'li',
        'blockquote', 'pre', 'code',
        'a', 'img', 'figure', 'figcaption',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'div', 'span',
    ];

    private const ALLOWED_ATTRS = [
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'th' => ['colspan', 'rowspan'],
        'td' => ['colspan', 'rowspan'],
    ];

    public static function looksLikeHtml(string $content): bool
    {
        return (bool) preg_match('/<(p|h[1-6]|ul|ol|li|div|blockquote|strong|em|b|i|u|a|img|figure|pre|table)\b[^>]*>/i', $content);
    }

    public static function sanitize(string $html): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        $prev = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $wrapped = '<!DOCTYPE html><html><body><div id="__root">'.$trimmed.'</div></body></html>';
            $dom->loadHTML('<?xml encoding="utf-8" ?>'.$wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            $root = $dom->getElementById('__root');
            if (! $root instanceof DOMElement) {
                return e(strip_tags($trimmed));
            }

            self::cleanNode($root);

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

    private static function cleanNode(DOMNode $node): void
    {
        if (! $node->hasChildNodes()) {
            return;
        }

        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            // Drop dangerous elements completely (including their inner text/code).
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea', 'select', 'meta', 'link', 'base', 'svg', 'math'], true)) {
                $node->removeChild($child);
                continue;
            }

            // Unwrap disallowed benign elements (keep children, remove wrapper tag).
            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                self::cleanNode($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            // Filter attributes against per-tag allowlist.
            $allowedForTag = self::ALLOWED_ATTRS[$tag] ?? [];
            if ($child->hasAttributes()) {
                $toRemove = [];
                foreach ($child->attributes as $attr) {
                    $attrName = strtolower($attr->nodeName);
                    $attrVal = trim((string) $attr->nodeValue);

                    if (! in_array($attrName, $allowedForTag, true) || str_starts_with($attrName, 'on')) {
                        $toRemove[] = $attr->nodeName;
                        continue;
                    }

                    if (in_array($attrName, ['href', 'src'], true)) {
                        $norm = preg_replace('/[\x00-\x20]+/', '', strtolower($attrVal)) ?? '';
                        $safe = str_starts_with($norm, '/')
                            || str_starts_with($norm, '#')
                            || str_starts_with($norm, 'https://')
                            || str_starts_with($norm, 'http://')
                            || ($attrName === 'href' && str_starts_with($norm, 'mailto:'));
                        if (! $safe) {
                            $toRemove[] = $attr->nodeName;
                        }
                    }
                }

                foreach ($toRemove as $name) {
                    $child->removeAttribute($name);
                }
            }

            if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }

            self::cleanNode($child);
        }
    }
}
