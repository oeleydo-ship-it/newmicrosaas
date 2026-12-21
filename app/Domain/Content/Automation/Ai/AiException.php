<?php

namespace App\Domain\Content\Automation\Ai;

use RuntimeException;

/** A failed AI call, with what the caller needs to know: is waiting likely to help, and may it have cost money? */
class AiException extends RuntimeException
{
    public const BILLING_NONE = 'none';

    public const BILLING_UNKNOWN = 'unknown';

    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly bool $isTransient = false,
        public readonly ?int $retryAfter = null,
        public readonly string $billing = self::BILLING_NONE,
    ) {
        parent::__construct($message);
    }

    public static function transient(string $reason, string $message, ?int $retryAfter = null, string $billing = self::BILLING_NONE): self
    {
        return new self($reason, $message, true, $retryAfter, $billing);
    }

    public static function permanent(string $reason, string $message): self
    {
        return new self($reason, $message);
    }

    /** @param array{status: int, body: array<string, mixed>, retry_after: ?int} $response a non-2xx answer */
    public static function fromResponse(string $provider, array $response): self
    {
        $status = $response['status'];
        $error = is_array($response['body']['error'] ?? null) ? $response['body']['error'] : [];
        $code = strtolower((string) (is_scalar($error['code'] ?? null) ? $error['code'] : '').' '.(is_scalar($error['type'] ?? null) ? $error['type'] : ''));
        // Providers echo parts of a rejected key: never store or show those.
        $detail = mb_substr((string) preg_replace('/\b(sk-|AIza|AQ\.)[\w*.\-]+/', '[key]', is_string($error['message'] ?? null) ? $error['message'] : ''), 0, 300);

        return match (true) {
            str_contains($code, 'insufficient_quota'), str_contains($code, 'billing') , $status === 402 => self::permanent('provider_quota', "{$provider}: the account has no credit or quota left."),
            $status === 429 => self::transient('rate_limited', "{$provider} is limiting requests.", $response['retry_after']),
            $status >= 500, $status === 408 => self::transient('unavailable', "{$provider} is temporarily unavailable (HTTP {$status}).", $response['retry_after']),
            $status === 401, $status === 403, str_contains($detail, 'API key not valid') => self::permanent('auth', "{$provider} refused the API key (HTTP {$status}). Check it in the AI settings."),
            $status === 404 => self::permanent('model_not_found', "{$provider} does not know this model or it is not available to this account."),
            default => self::permanent('bad_request', "{$provider} rejected the request (HTTP {$status}). {$detail}"),
        };
    }
}
