<?php

namespace App\Domain\Extraction\Exceptions;

/** Missing/invalid AI driver, missing or rejected API key. Terminal: retrying cannot help. */
class AiNotConfiguredException extends ExtractionException
{
    public function __construct(string $message = 'AI client is not configured.')
    {
        parent::__construct($message, 'ai_not_configured', 'Automatic listing generation is temporarily unavailable.');
    }
}
