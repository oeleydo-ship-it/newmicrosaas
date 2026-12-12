<?php

namespace App\Domain\Extraction\Exceptions;

/**
 * An extraction failure with a stable machine code (stored in submissions.failure_reason and
 * extraction_jobs.error_code). getMessage() is for logs; show publicMessage() to users.
 */
abstract class ExtractionException extends \RuntimeException
{
    public function __construct(string $message, public readonly string $reason, private readonly string $public = 'We could not analyze that website.', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function publicMessage(): string
    {
        return $this->public;
    }
}
