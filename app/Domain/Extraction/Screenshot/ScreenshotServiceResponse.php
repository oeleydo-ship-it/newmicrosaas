<?php

namespace App\Domain\Extraction\Screenshot;

final class ScreenshotServiceResponse
{
    /** @param array<string, mixed> $body decoded JSON object ([] when the body was not a JSON object) */
    public function __construct(public readonly int $status, public readonly array $body = []) {}
}
