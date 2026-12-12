<?php

namespace App\Domain\Extraction\Data;

final class AiResult
{
    /** @param array<string, mixed> $data raw, UNVALIDATED model output */
    public function __construct(public readonly array $data, public readonly int $tokensIn = 0, public readonly int $tokensOut = 0) {}
}
