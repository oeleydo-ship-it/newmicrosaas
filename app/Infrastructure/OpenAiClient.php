<?php

namespace App\Infrastructure;

use App\Contracts\AiClient;
use App\Domain\Catalog\Models\Category;
use App\Domain\Extraction\Data\AiResult;
use App\Domain\Extraction\Data\ExtractedContent;
use App\Domain\Extraction\Data\ExtractedMetadata;
use App\Domain\Extraction\Exceptions\AiNotConfiguredException;
use App\Domain\Extraction\Exceptions\AiRequestRejectedException;
use App\Domain\Extraction\Exceptions\AiTransientException;
use App\Domain\Extraction\Exceptions\InvalidAiOutputException;
use App\Domain\Extraction\Schema\ListingSchema;
use App\Domain\Extraction\Services\PromptBuilder;
use Closure;
use OpenAI;
use OpenAI\Contracts\ClientContract;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Exceptions\RateLimitException;
use OpenAI\Exceptions\ServerException;
use OpenAI\Exceptions\TransporterException;

/**
 * OpenAI chat completions with strict json_schema structured output. The API key comes only from
 * config('ai.openai.api_key') (env OPENAI_API_KEY); it is never logged and exceptions never include request bodies.
 */
class OpenAiClient implements AiClient
{
    /** @param (Closure(string): ClientContract)|null $clientFactory receives the api key; replaced in tests */
    public function __construct(
        private readonly ListingSchema $schema,
        private readonly PromptBuilder $prompts,
        private readonly ?Closure $clientFactory = null,
    ) {}

    public function assertConfigured(): void
    {
        if (trim((string) config('ai.openai.api_key')) === '') {
            throw new AiNotConfiguredException('OPENAI_API_KEY is not set.');
        }
    }

    public function generateListing(ExtractedContent $content, ExtractedMetadata $meta): AiResult
    {
        $this->assertConfigured();
        $key = (string) config('ai.openai.api_key');

        $categories = Category::query()->orderBy('name')->pluck('name')->all();
        $maxOut = (int) config('ai.max_output_tokens', 550);
        $ceiling = (int) config('ai.max_tokens_per_submission', 20000);
        // Keep input text tight (default 2,500 chars ≈ 625 tokens) to minimize API token usage.
        $maxInputChars = (int) config('ai.max_input_chars', 2500);
        $textBudget = min($maxInputChars, max(500, ($ceiling - $maxOut - 1500) * 4));

        $system = $this->prompts->systemPrompt($categories);
        $user = $this->prompts->userMessage($content, $meta, $textBudget);
        $client = $this->clientFactory !== null ? ($this->clientFactory)($key) : $this->makeClient($key);

        $jsonSchema = $this->schema->jsonSchema($categories);

        $baseUrl = trim((string) config('ai.openai.base_url', ''));
        $plainJson = fn () => $client->chat()->create([
            'model' => config('ai.model'),
            'temperature' => (float) config('ai.temperature'),
            'max_tokens' => $maxOut,
            'messages' => [
                ['role' => 'system', 'content' => $system."\n\nReturn ONLY a valid JSON object matching this exact JSON Schema:\n".json_encode($jsonSchema)],
                ['role' => 'user', 'content' => $user],
            ],
            'response_format' => ['type' => 'json_object'],
            ...DeepSeek::options($baseUrl),
        ]);

        try {
            // DeepSeek documents only plain JSON mode, so the strict form is not tried there.
            $response = DeepSeek::isHost($baseUrl) ? $plainJson() : $client->chat()->create([
                'model' => config('ai.model'),
                'temperature' => (float) config('ai.temperature'),
                'max_completion_tokens' => $maxOut,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $user],
                ],
                'response_format' => [
                    'type' => 'json_schema',
                    'json_schema' => ['name' => 'listing', 'strict' => true, 'schema' => $jsonSchema],
                ],
            ]);
        } catch (RateLimitException|ServerException|TransporterException $e) {
            throw new AiTransientException('AI provider unavailable: '.$e::class, $e);
        } catch (ErrorException $e) {
            $status = $e->getStatusCode();
            // Some OpenAI-compatible relays (Qwen, GLM, DeepSeek, Mistral) reject strict json_schema or max_completion_tokens;
            // fall back cleanly to json_object + max_tokens with the schema in the system prompt.
            if ($status === 400 && $baseUrl !== '' && ! DeepSeek::isHost($baseUrl)) {
                try {
                    $response = $plainJson();
                } catch (ErrorException $fallbackError) {
                    throw new AiRequestRejectedException('AI provider rejected the request (HTTP '.$fallbackError->getStatusCode().', '.($fallbackError->getErrorCode() ?? 'n/a').').');
                }
            } elseif ($status === 401 || $status === 403) {
                throw new AiNotConfiguredException('AI provider rejected the credentials (HTTP '.$status.').');
            } elseif ($status === 429 || $status >= 500) {
                throw new AiTransientException('AI provider error (HTTP '.$status.').', $e);
            } else {
                throw new AiRequestRejectedException('AI provider rejected the request (HTTP '.$status.', '.($e->getErrorCode() ?? 'n/a').').');
            }
        }

        $choice = $response->choices[0] ?? null;
        $tokensIn = (int) ($response->usage?->promptTokens ?? 0);
        $tokensOut = (int) ($response->usage?->completionTokens ?? 0);
        if ($choice === null || $choice->finishReason === 'length' || ! is_string($choice->message->content) || $choice->message->content === '') {
            throw new InvalidAiOutputException('Model returned no usable content (finish_reason='.($choice->finishReason ?? 'none').').');
        }
        $data = json_decode($choice->message->content, true, 32);
        if (! is_array($data) || array_is_list($data)) {
            throw new InvalidAiOutputException('Model output was not a JSON object.');
        }

        return new AiResult($this->normalizeOutput($data, $categories, $meta), $tokensIn, $tokensOut);
    }

    /**
     * Safely clamps minor over-length strings/lists and matches categories case-insensitively
     * so third-party OpenAI-compatible models (DeepSeek, Qwen, GLM, Mistral) don't fail submissions
     * over a 72-char seo_title or an extra tag.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $categories
     * @return array<string, mixed>
     */
    private function normalizeOutput(array $data, array $categories, ExtractedMetadata $meta): array
    {
        $catLookup = [];
        foreach ($categories as $name) {
            $catLookup[mb_strtolower($name)] = $name;
        }

        foreach (ListingSchema::TEXT as $key => [$max, $multiline]) {
            if (! isset($data[$key]) || ! is_string($data[$key])) {
                continue;
            }
            $s = trim(strip_tags($data[$key]));
            if (mb_strlen($s) > $max) {
                $s = rtrim(mb_substr($s, 0, $max));
            }
            $data[$key] = $s === '' ? null : $s;
        }

        if (empty($data['name'])) {
            $fallback = $meta->name->value ?? $meta->ogTitle->value ?? $meta->title->value ?? 'Untitled Website';
            $data['name'] = rtrim(mb_substr(trim(strip_tags((string) $fallback)), 0, ListingSchema::TEXT['name'][0])) ?: 'Untitled Website';
        }

        // Match primary_category case-insensitively against allowed categories; null if unmatched.
        if (isset($data['primary_category']) && is_string($data['primary_category'])) {
            $key = mb_strtolower(trim($data['primary_category']));
            $data['primary_category'] = $catLookup[$key] ?? null;
        } else {
            $data['primary_category'] = null;
        }

        foreach (ListingSchema::LISTS as $key => [$maxItems, $maxLen, $lower]) {
            if (! isset($data[$key]) || ! is_array($data[$key])) {
                $data[$key] = [];
                continue;
            }
            $items = [];
            foreach ($data[$key] as $item) {
                if (! is_string($item)) {
                    continue;
                }
                $s = trim(strip_tags($item));
                if ($s === '') {
                    continue;
                }
                if ($key === 'secondary_categories') {
                    $matched = $catLookup[mb_strtolower($s)] ?? null;
                    if ($matched === null || $matched === $data['primary_category']) {
                        continue;
                    }
                    $s = $matched;
                } else {
                    if (mb_strlen($s) > $maxLen) {
                        $s = rtrim(mb_substr($s, 0, $maxLen));
                    }
                    if ($lower) {
                        $s = mb_strtolower($s);
                    }
                }
                if (! in_array($s, $items, true)) {
                    $items[] = $s;
                }
                if (count($items) >= $maxItems) {
                    break;
                }
            }
            $data[$key] = $items;
        }

        $type = is_string($data['product_type'] ?? null) ? strtolower(trim($data['product_type'])) : 'unknown';
        $data['product_type'] = in_array($type, ListingSchema::PRODUCT_TYPES, true) ? $type : 'unknown';

        $pricing = is_string($data['pricing_model'] ?? null) ? strtolower(trim($data['pricing_model'])) : 'unknown';
        $data['pricing_model'] = in_array($pricing, ListingSchema::PRICING_MODELS, true) ? $pricing : 'unknown';

        return $data;
    }

    private function makeClient(string $key): ClientContract
    {
        $factory = OpenAI::factory()
            ->withApiKey($key)
            ->withHttpClient(OpenAiHttpClientFactory::make((int) config('ai.timeout', 45)));

        $baseUrl = trim((string) config('ai.openai.base_url', ''));
        if ($baseUrl !== '') {
            $factory = $factory->withBaseUri($baseUrl);
        }

        return $factory->make();
    }
}
