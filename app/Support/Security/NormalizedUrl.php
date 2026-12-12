<?php

namespace App\Support\Security;

final class NormalizedUrl
{
    public function __construct(
        public readonly string $scheme,
        /** Lowercase ASCII (punycode) hostname, never an IP literal. */
        public readonly string $host,
        /** Stable form: scheme://host[:non-default-port]/path[?sorted-query], no fragment, no tracking params. */
        public readonly string $canonical,
        /** Registrable-ish domain (see UrlNormalizer docs for the limitation). */
        public readonly string $domain,
        /** Effective port (explicit or scheme default). */
        public readonly int $port = 0,
    ) {}
}
