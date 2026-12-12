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
}
