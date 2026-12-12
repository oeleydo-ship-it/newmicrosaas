<?php

namespace App\Domain\Extraction\Data;

/** One extracted value with provenance. `source` is a stable label (see docs/EXTRACTION.md), `confidence` is 0-1. */
final class ExtractedField
{
    public function __construct(
        public readonly ?string $value = null,
        public readonly string $source = 'missing',
        public readonly float $confidence = 0.0,
    ) {}

    public static function missing(): self
    {
        return new self;
    }

    public function isPresent(): bool
    {
        return $this->value !== null && $this->value !== '';
    }

    /** @param callable(string): ?string $fn */
    public function map(callable $fn): self
    {
        return $this->isPresent() ? new self($fn($this->value), $this->source, $this->confidence) : $this;
    }
}
