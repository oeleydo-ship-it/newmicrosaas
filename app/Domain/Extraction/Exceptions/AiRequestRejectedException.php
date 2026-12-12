<?php

namespace App\Domain\Extraction\Exceptions;

/** The provider refused the request (4xx other than 429/auth). Terminal. */
class AiRequestRejectedException extends ExtractionException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 'ai_request_rejected', 'We could not generate a listing for that website.');
    }
}
