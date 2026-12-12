<?php

namespace App\Support\Security;

/**
 * A permitted request failed for network or remote reasons (not a policy violation).
 * `reason`: timeout, connect_failed, dns_failed, http_status, transport_error. `status` is set for http_status.
 *
 * getMessage() is for logs and developers ONLY; show publicMessage() to end users.
 */
class FetchFailedException extends \RuntimeException
{
    public const PUBLIC_MESSAGE = "We couldn't reach that website.";

    public function __construct(string $message, public readonly string $reason = 'transport_error', public readonly ?int $status = null)
    {
        parent::__construct($message);
    }

    /** Safe to show to end users; identical for dns_failed, timeout, connect_failed, transport_error (no probe oracle). */
    public function publicMessage(): string
    {
        return $this->reason === 'http_status' ? 'The website responded with an error.' : self::PUBLIC_MESSAGE;
    }
}
