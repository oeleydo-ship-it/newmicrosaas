<?php

namespace App\Support\Security;

final class FetchedPage
{
    /** @param list<string> $redirects URLs that answered with a redirect, in order (excludes the final URL) */
    public function __construct(
        public readonly string $finalUrl,
        public readonly int $status,
        /** Lowercase media type without parameters, e.g. "text/html". */
        public readonly string $contentType,
        public readonly string $body,
        public readonly array $redirects = [],
        /** @var array<string, string> response headers of the final hop, lowercased names */
        public readonly array $headers = [],
    ) {}
}
