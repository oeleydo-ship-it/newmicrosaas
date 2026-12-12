<?php

namespace App\Domain\Extraction\Exceptions;

/** Provider 429/5xx, timeout or connection failure. Rethrown by the job so the queue retries with backoff. */
class AiTransientException extends ExtractionException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, 'ai_unavailable', 'Our listing generator is busy. Please try again shortly.', $previous);
    }
}
