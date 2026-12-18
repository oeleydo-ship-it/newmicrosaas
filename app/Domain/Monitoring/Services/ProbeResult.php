<?php

namespace App\Domain\Monitoring\Services;

final class ProbeResult
{
    public function __construct(
        public readonly bool $isUp,
        public readonly ?int $statusCode,
        public readonly int $responseMs,
        /** Internal reason code for logs/monitor rows (timeout, http_status, blocked:private_ip, ...); never shown to users. */
        public readonly ?string $error,
        /** Safe to show: identical for every network/private-address outcome, so the tool is no probe oracle. */
        public readonly string $publicMessage,
        public readonly bool $invalidUrl = false,
        public readonly ?string $finalUrl = null,
        public readonly int $redirects = 0,
    ) {}
}
