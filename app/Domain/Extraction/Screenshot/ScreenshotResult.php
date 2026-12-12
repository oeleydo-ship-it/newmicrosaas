<?php

namespace App\Domain\Extraction\Screenshot;

final class ScreenshotResult
{
    /** @param list<array{kind: string, path: string}> $files */
    public function __construct(public readonly array $files = []) {}

    public static function none(): self
    {
        return new self;
    }

    public function isEmpty(): bool
    {
        return $this->files === [];
    }
}
