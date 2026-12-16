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
        $maxOut = (int) config('ai.max_output_tokens');
        $ceiling = (int) config('ai.max_tokens_per_submission');
        // ~4 characters per token; leave room for the system prompt, schema and the output.
        $textBudget = max(500, ($ceiling - $maxOut - 1500) * 4);

        $system = $this->prompts->systemPrompt($categories);
        $user = $this->prompts->userMessage($content, $meta, $textBudget);
        $client = $this->clientFactory !== null ? ($this->clientFactory)($key) : $this->makeClient($key);

        $jsonSchema = $this->schema->jsonSchema($categories);

        try {
            $response = $client->chat()->create([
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
            if ($status === 400 && trim((string) config('ai.openai.base_url', '')) !== '') {
                try {
                    $fallbackSystem = $system."\n\nReturn ONLY a valid JSON object matching this exact JSON Schema:\n".json_encode($jsonSchema);
                    $response = $client->chat()->create([
                        'model' => config('ai.model'),
                        'temperature' => (float) config('ai.temperature'),
                        'max_tokens' => $maxOut,
                        'messages' => [
                            ['role' => 'system', 'content' => $fallbackSystem],
                            ['role' => 'user', 'content' => $user],
                        ],
                        'response_format' => ['type' => 'json_object'],
                    ]);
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

        return new AiResult($data, $tokensIn, $tokensOut);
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
