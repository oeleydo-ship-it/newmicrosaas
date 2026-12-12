<?php

namespace App\Domain\Extraction\Screenshot;

/**
 * Raw (not yet optimized, not yet stored) screenshots keyed by viewport ('desktop'|'mobile'), plus an error code when
 * something went wrong. A missing screenshot is a normal outcome; `error` is only for observability
 * (extraction_jobs.screenshot_error).
 */
final class ScreenshotResult
{
    /** @param array<string, string> $images viewport => PNG/JPEG bytes */
    public function __construct(public readonly array $images = [], public readonly ?string $error = null) {}

    public static function none(): self
    {
        return new self;
    }

    public static function failed(string $code): self
    {
        return new self([], $code);
    }

    public function isEmpty(): bool
    {
        return $this->images === [];
    }
}
