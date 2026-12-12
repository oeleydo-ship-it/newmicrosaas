<?php

namespace App\Support\Security;

/**
 * A URL (or redirect target, or resolved address) violates the outbound-request policy.
 * `reason` is a stable machine-readable code (bad_scheme, userinfo, ip_literal, blocked_host, invalid_host, bad_port,
 * bad_characters, url_too_long, private_ip, redirect_to_private, too_many_redirects, https_downgrade, bad_redirect,
 * body_too_large, bad_content_type, pin_mismatch). `host` is only ever the (already validated or best-effort parsed)
 * hostname; it never carries path, query or body.
 */
class UnsafeUrlException extends \RuntimeException
{
    public function __construct(string $message, public readonly string $reason, public readonly ?string $host = null)
    {
        parent::__construct($message);
    }

    public function withReason(string $reason): self
    {
        return new self($this->getMessage(), $reason, $this->host);
    }
}
