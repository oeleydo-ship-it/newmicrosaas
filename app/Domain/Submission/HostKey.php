<?php

namespace App\Domain\Submission;

use App\Support\Security\NormalizedUrl;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;

/**
 * The host identity used for duplicate detection: lowercase punycode host, leading "www." removed, and null for a
 * bare shared-hosting suffix (which identifies nobody). Stored in products.website_host and
 * extraction_results.final_host so lookups are plain indexed equality.
 */
class HostKey
{
    public function __construct(private readonly UrlNormalizer $normalizer) {}

    public static function make(): self
    {
        return app(self::class);
    }

    /** Key for an arbitrary stored URL (tolerates missing scheme, userinfo, odd case and Unicode IDNs); null if unusable. */
    public function fromUrl(?string $url): ?string
    {
        $n = $this->normalize($url);

        return $n === null ? null : $this->fromHost($n->host);
    }

    public function fromHost(string $host): ?string
    {
        $host = strtolower($host);
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return in_array($host, (array) config('submission.shared_hosting_suffixes', []), true) ? null : $host;
    }

    /** Lenient normalization of a legacy/free-text URL. Null if it cannot be made into a safe public URL. */
    public function normalize(?string $url): ?NormalizedUrl
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (! preg_match('#^[A-Za-z][A-Za-z0-9+.\-]*://#', $url)) {
            $url = 'https://'.ltrim($url, '/');
        }
        // Drop userinfo from the authority only (anything before the first "@" that precedes any / ? #).
        $url = preg_replace('#^([A-Za-z][A-Za-z0-9+.\-]*://)[^/?\#@]*@#', '$1', $url) ?? $url;

        try {
            return $this->normalizer->normalize($url);
        } catch (UnsafeUrlException) {
            return null;
        }
    }
}
