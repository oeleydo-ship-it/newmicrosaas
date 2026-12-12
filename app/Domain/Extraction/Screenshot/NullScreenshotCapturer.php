<?php

namespace App\Domain\Extraction\Screenshot;

/** Default binding until the Playwright service exists: "no screenshot", which is a valid outcome. */
class NullScreenshotCapturer implements ScreenshotCapturer
{
    public function capture(string $finalUrl): ScreenshotResult
    {
        return ScreenshotResult::none();
    }
}
