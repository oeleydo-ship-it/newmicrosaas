<?php

namespace App\Support\Security;

final class TransportRequest
{
    public function __construct(
        /** Full URL using the ORIGINAL hostname (so Host header and TLS SNI/verification use it). */
        public readonly string $url,
        public readonly string $scheme,
        public readonly string $host,
        public readonly int $port,
        /** The one validated address the socket must connect to. */
        public readonly string $pinnedIp,
        /** @var array<string,string> */
        public readonly array $headers,
        public readonly int $timeoutMs,
        public readonly int $connectTimeoutMs,
    ) {}
}
