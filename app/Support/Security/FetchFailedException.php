<?php

namespace App\Support\Security;

/**
 * A permitted request failed for network or remote reasons (not a policy violation).
 * `reason`: timeout, connect_failed, dns_failed, http_status, transport_error. `status` is set for http_status.
 */
class FetchFailedException extends \RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'transport_error', public readonly ?int $status = null)
    {
        parent::__construct($message);
    }
}
