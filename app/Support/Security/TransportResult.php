<?php

namespace App\Support\Security;

final class TransportResult
{
    public function __construct(
        public readonly int $status,
        /** @var array<string,string> lowercased names */
        public readonly array $headers,
        /** The peer address actually connected to (CURLINFO_PRIMARY_IP), for the pin check. */
        public readonly ?string $primaryIp = null,
    ) {}
}
