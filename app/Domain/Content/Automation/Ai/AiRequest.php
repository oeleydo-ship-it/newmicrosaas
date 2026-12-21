<?php

namespace App\Domain\Content\Automation\Ai;

final class AiRequest
{
    /** @param array<string, mixed> $schema JSON schema of the answer */
    public function __construct(
        public readonly string $model,
        public readonly string $system,
        public readonly string $prompt,
        public readonly array $schema,
        public readonly int $maxTokens,
        public readonly string $operation,
    ) {}
}
