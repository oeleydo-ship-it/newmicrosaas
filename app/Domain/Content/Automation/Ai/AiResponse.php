<?php

namespace App\Domain\Content\Automation\Ai;

/** What came back, including its usage: a refused or cut-off answer is billed too. */
final class AiResponse
{
    public const OK = 'ok';

    public const TRUNCATED = 'truncated';

    public const REFUSED = 'refused';

    public function __construct(
        public readonly string $content,   // JSON text, or image bytes
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly string $finish = self::OK,
        public readonly int $images = 0,
    ) {}
}
