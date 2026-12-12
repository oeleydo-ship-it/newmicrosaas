<?php

namespace App\Domain\Extraction\Screenshot;

/** The screenshot service could not be reached or did not answer in time. `reason` is 'timeout' or 'unavailable'. */
class ScreenshotServiceUnavailable extends \RuntimeException
{
    public function __construct(public readonly string $reason = 'unavailable')
    {
        parent::__construct("Screenshot service {$reason}.");
    }
}
