<?php

namespace App\Support\Security;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Sanitizes uploaded SVG files so vector logos & graphics can be uploaded safely
 * without allowing XSS (<script>, event handlers, javascript: URIs, or XXE entities).
 */
class SvgSanitizer
{
    private const FORBIDDEN_TAGS = [
        'script',
        'foreignobject',
        'iframe',
        'object',
        'embed',
        'applet',
        'link',
        'meta',
        'base',
        'handler',
        'listener',
        'animate',
        'animatemotion',
        'animatetransform',
        'set',
    ];

    public static function isSvg(string $bytes): bool
    {
        $head = ltrim(substr($bytes, 0, 1024));
        if ($head === '') {
            return false;
        }

        return (bool) preg_match('/^(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*<svg[\s>]/is', $head);
    }

    /**
     * Returns clean, sanitized SVG XML or null if invalid / unsafe.
     */
    public static function sanitize(string $bytes): ?string
    {
        if (! self::isSvg($bytes)) {
            return null;
        }

        // Refuse DOCTYPE / ENTITY declarations outright (prevents XXE & billion laughs).
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $bytes)) {
            return null;
        }

        $prev = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument;
            $loaded = $dom->loadXML($bytes, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if (! $loaded || ! $dom->documentElement instanceof DOMElement) {
                return null;
            }

            if (strtolower($dom->documentElement->localName) !== 'svg') {
                return null;
            }

            self::cleanAttributes($dom->documentElement);
            self::cleanNode($dom->documentElement);

            $output = $dom->saveXML($dom->documentElement);

            return is_string($output) && trim($output) !== '' ? $output : null;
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
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->localName);
                if (in_array($tag, self::FORBIDDEN_TAGS, true)) {
                    $node->removeChild($child);
                    continue;
                }

                self::cleanAttributes($child);
                self::cleanNode($child);
            }
        }
    }

    private static function cleanAttributes(DOMElement $element): void
    {
        if (! $element->hasAttributes()) {
            return;
        }

        $toRemove = [];
        foreach ($element->attributes as $attr) {
            $name = strtolower($attr->nodeName);
            $local = strtolower($attr->localName);
            $value = trim((string) $attr->nodeValue);

            if (str_starts_with($local, 'on') || str_starts_with($name, 'on')) {
                $toRemove[] = $attr->nodeName;
                continue;
            }

            if (in_array($local, ['href', 'src', 'action', 'formaction'], true)) {
                $normalized = preg_replace('/[\x00-\x20]+/', '', strtolower($value)) ?? '';
                if (
                    str_starts_with($normalized, 'javascript:')
                    || str_starts_with($normalized, 'vbscript:')
                    || str_starts_with($normalized, 'data:text/html')
                    || str_starts_with($normalized, 'data:application/')
                ) {
                    $toRemove[] = $attr->nodeName;
                }
            }

            if ($local === 'style' && preg_match('/expression\s*\(|javascript:|behavior\s*:|@import/i', $value)) {
                $toRemove[] = $attr->nodeName;
            }
        }

        foreach ($toRemove as $attrName) {
            $element->removeAttribute($attrName);
        }
    }
}
