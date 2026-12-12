<?php

namespace App\Domain\Extraction\Services;

use App\Domain\Extraction\Exceptions\ExtractionException;
use App\Support\Security\FetchFailedException;
use App\Support\Security\UnsafeUrlException;
use Throwable;

/** Maps an exception to a machine code and a message that is safe to show to the submitter. */
class FailureMessages
{
    /** @return array{0: string, 1: string} [code, public message] */
    public static function for(Throwable $e): array
    {
        return match (true) {
            $e instanceof UnsafeUrlException, $e instanceof FetchFailedException, $e instanceof ExtractionException => [$e->reason, $e->publicMessage()],
            default => ['extraction_failed', 'Something went wrong while analyzing that website. Please try again.'],
        };
    }

    /**
     * Failure codes where trying again can plausibly succeed (network blips, a busy or flaky model). Policy refusals
     * (private/blocked addresses, bad schemes), missing configuration, budget and duplicate failures are NOT retryable:
     * the same input would fail the same way.
     */
    public const RETRYABLE = ['timeout', 'connect_failed', 'dns_failed', 'transport_error', 'http_status', 'ai_unavailable', 'ai_invalid_output', 'extraction_failed'];

    public static function isRetryable(?string $code): bool
    {
        return $code !== null && in_array($code, self::RETRYABLE, true);
    }

    /**
     * The user-safe message for a STORED machine code. The status endpoint uses this (never raw stored text), so even a
     * row written by older code or a bug can not leak an exception message.
     */
    public static function messageFor(?string $code): string
    {
        return match ($code) {
            'bad_scheme', 'userinfo', 'ip_literal', 'blocked_host', 'invalid_host', 'bad_port', 'bad_characters', 'url_too_long' => "That doesn't look like a valid public website address.",
            'body_too_large', 'bad_content_type' => "That address doesn't point to a normal web page.",
            'http_status' => 'The website responded with an error.',
            'private_ip', 'redirect_to_private', 'pin_mismatch', 'too_many_redirects', 'https_downgrade', 'bad_redirect', 'timeout', 'connect_failed', 'dns_failed', 'transport_error' => FetchFailedException::PUBLIC_MESSAGE,
            'ai_unavailable' => 'Our listing generator is busy. Please try again shortly.',
            'ai_invalid_output' => 'We could not generate a reliable listing for that website. Please try again.',
            'ai_not_configured' => 'Automatic listing generation is temporarily unavailable.',
            'ai_budget_exceeded', 'ai_request_rejected' => 'We could not generate a listing for that website.',
            'duplicate' => 'This website is already listed in the directory.',
            default => 'Something went wrong while analyzing that website. Please try again.',
        };
    }
}
