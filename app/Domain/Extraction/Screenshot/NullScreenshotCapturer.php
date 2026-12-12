<?php

namespace App\Domain\Extraction\Screenshot;

/** Used when screenshots.driver=null (tests, or no service configured): "no screenshot", which is a valid outcome. */
class NullScreenshotCapturer implements ScreenshotCapturer
{
    public function capture(string $finalUrl): ScreenshotResult
    {
        return ScreenshotResult::none();
    }
}
