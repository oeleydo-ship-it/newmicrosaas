<?php

namespace App\Domain\Extraction\Data;

/** A re-encoded (WebP, metadata-free) image ready to store. */
final class OptimizedImage
{
    public readonly string $sha256;

    public function __construct(
        public readonly string $bytes,
        public readonly int $width,
        public readonly int $height,
        public readonly string $mime = 'image/webp',
    ) {
        $this->sha256 = hash('sha256', $bytes);
    }

    public function size(): int
    {
        return strlen($this->bytes);
    }
}
