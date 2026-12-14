<?php

namespace App\Domain\Owner\Data;

final readonly class VerificationResult
{
    public function __construct(
        public bool $passed,
        public ?string $reason = null,
    ) {}

    public static function ok(): self
    {
        return new self(true);
    }

    public static function fail(string $reason): self
    {
        return new self(false, $reason);
    }
}
