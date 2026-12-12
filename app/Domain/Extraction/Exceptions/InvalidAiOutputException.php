<?php

namespace App\Domain\Extraction\Exceptions;

/** The model's output did not satisfy ListingSchema. Terminal for the attempt; the user may resubmit. */
class InvalidAiOutputException extends ExtractionException
{
    public function __construct(string $message)
    {
        parent::__construct($message, 'ai_invalid_output', 'We could not generate a reliable listing for that website. Please try again.');
    }
}
