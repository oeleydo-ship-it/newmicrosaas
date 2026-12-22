<?php

namespace App\Domain\Indexing\Services;

use RuntimeException;

/** A search engine said no, or did not answer. The message is shown to the Super Admin and never holds a key. */
class SubmissionFailed extends RuntimeException
{
    public function __construct(string $message, public readonly bool $temporary, public readonly ?int $httpStatus = null, public readonly int $retryAfter = 0)
    {
        parent::__construct($message);
    }

    /** Worth another try: too many requests, or trouble on their side. */
    public static function answer(int $status, string $retryAfter, string $message, bool $temporary = false): self
    {
        return new self($message, $temporary || $status === 429 || $status >= 500, $status, ctype_digit($retryAfter) ? min((int) $retryAfter, 86400) : 0);
    }
}
