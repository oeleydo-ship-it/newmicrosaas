<?php

namespace App\Domain\Extraction\Screenshot;

interface ScreenshotCapturer
{
    /**
     * Capture screenshots of a page that SafeFetcher already vetted. A missing screenshot (empty result) is a normal
     * outcome and must never fail extraction; implementations should return ScreenshotResult::none() on any failure.
     */
    public function capture(string $finalUrl): ScreenshotResult;
}
