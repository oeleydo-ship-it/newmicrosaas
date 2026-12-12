<?php

namespace App\Domain\Extraction\Exceptions;

/** An image candidate or screenshot was refused. `reason` is a stable code recorded in extraction_results.assets.skipped. */
class ImageRejectedException extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
