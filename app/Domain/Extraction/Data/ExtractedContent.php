<?php

namespace App\Domain\Extraction\Data;

final class ExtractedContent
{
    /**
     * @param  list<string>  $headings  h2/h3, max 20
     * @param  list<string>  $pricingSnippets  lines that explicitly mention a price/free/per-period, max 10
     * @param  list<string>  $features  feature-like list items, max 15
     */
    public function __construct(
        public readonly ?string $mainHeading = null,
        public readonly array $headings = [],
        public readonly string $text = '',
        public readonly array $pricingSnippets = [],
        public readonly array $features = [],
    ) {}

    public function hasPricingEvidence(): bool
    {
        return $this->pricingSnippets !== [];
    }

    /** @param callable(string): string $fn */
    public function map(callable $fn): self
    {
        return new self(
            $this->mainHeading === null ? null : $fn($this->mainHeading),
            array_map($fn, $this->headings),
            $fn($this->text),
            array_map($fn, $this->pricingSnippets),
            array_map($fn, $this->features),
        );
    }
}
