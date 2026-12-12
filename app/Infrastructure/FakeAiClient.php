<?php

namespace App\Infrastructure;

use App\Contracts\AiClient;
use App\Domain\Extraction\Data\AiResult;
use App\Domain\Extraction\Data\ExtractedContent;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Services\PromptBuilder;
use Throwable;

/**
 * Deterministic AiClient for tests and local development: derives a listing from the extracted metadata only (no
 * invention). Records the exact user message it would have sent, so tests can assert the prompt contract.
 */
class FakeAiClient implements AiClient
{
    /** @var list<string> */
    public array $userMessages = [];

    /** @var list<ExtractedContent> */
    public array $contents = [];

    private ?array $response = null;

    private ?Throwable $failure = null;

    /** @param array<string, mixed> $data raw model output to return (unvalidated) */
    public function respondWith(array $data): self
    {
        $this->response = $data;

        return $this;
    }

    public function failWith(Throwable $e): self
    {
        $this->failure = $e;

        return $this;
    }

    public function assertConfigured(): void {}

    public function generateListing(ExtractedContent $content, ExtractedMetadata $meta): AiResult
    {
        $user = (new PromptBuilder)->userMessage($content, $meta);
        $this->userMessages[] = $user;
        $this->contents[] = $content;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return new AiResult($this->response ?? $this->derive($content, $meta), (int) ceil(strlen($user) / 4), 200);
    }

    /** @return array<string, mixed> */
    private function derive(ExtractedContent $content, ExtractedMetadata $meta): array
    {
        $name = $meta->name->value ?? $meta->title->value ?? $content->mainHeading ?? 'Unknown product';
        $desc = $meta->description->value ?? $meta->ogDescription->value;
        $cut = fn (?string $s, int $n): ?string => $s === null ? null : mb_substr($s, 0, $n);

        return [
            'name' => $cut($name, 120),
            'tagline' => $cut($desc, 160),
            'short_description' => $cut($desc, 300),
            'long_description' => $cut($desc, 3000),
            'primary_category' => null,
            'secondary_categories' => [],
            'tags' => [],
            'features' => array_map(fn ($f) => mb_substr($f, 0, 140), array_slice($content->features, 0, 5)),
            'target_audience' => [],
            'use_cases' => [],
            'product_type' => 'website',
            'pricing_model' => 'unknown',
            'seo_title' => $cut($name, 70),
            'seo_description' => $cut($desc, 170),
            'alternatives_search_terms' => [],
        ];
    }
}
