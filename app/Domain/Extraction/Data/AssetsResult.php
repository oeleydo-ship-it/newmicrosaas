<?php

namespace App\Domain\Extraction\Data;

/** What OptimizeImages stored; persisted as extraction_results.assets (see docs/SCREENSHOTS.md for the shape). */
final class AssetsResult
{
    /**
     * @param  array<string, array<string, mixed>>  $screenshots  desktop|mobile|desktop_thumb => {path,width,height,bytes,mime}
     * @param  array<string, array<string, mixed>>  $images  logo|og_image|favicon => {path,width,height,bytes,mime,source_url}
     * @param  array{kind: string, reason: string}|null  $chosenLogo
     * @param  list<array{kind: string, url: ?string, reason: string}>  $skipped
     */
    public function __construct(
        public array $screenshots = [],
        public array $images = [],
        public ?array $chosenLogo = null,
        public array $skipped = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'screenshots' => $this->screenshots,
            'images' => $this->images,
            'chosen_logo' => $this->chosenLogo,
            'skipped' => $this->skipped,
        ];
    }
}
