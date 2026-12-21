<?php

namespace App\Infrastructure;

use App\Contracts\AiSearchTranslator;
use App\Domain\Extraction\Exceptions\AiNotConfiguredException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Translates natural-language search queries via OpenAI JSON mode into `{category, pricing, tags, q}`.
 * Never returns products — only structured filters validated downstream against the database.
 */
class OpenAiSearchTranslator implements AiSearchTranslator
{
    public function translate(string $query, array $allowedCategories, array $allowedTags, array $allowedPricing): array
    {
        $apiKey = (string) config('ai.openai.api_key', '');
        if ($apiKey === '') {
            throw new AiNotConfiguredException('OPENAI_API_KEY is not configured.');
        }

        $system = 'You translate a user search query for an AI SaaS directory into JSON with exact keys: '
            .'{"category": string|null, "pricing": string|null, "tags": string[], "q": string}. '
            .'Pick category ONLY from: '.implode(', ', array_keys($allowedCategories)).'. '
            .'Pick pricing ONLY from: '.implode(', ', $allowedPricing).'. '
            .'Pick tags ONLY from: '.implode(', ', array_keys($allowedTags)).'. '
            .'Put remaining search keywords in q (or empty string if fully covered by filters). Never invent slugs or products.';

        $baseUrl = rtrim(trim((string) config('ai.openai.base_url', '')) ?: 'https://api.openai.com/v1', '/');

        $response = Http::withToken($apiKey)
            ->timeout((int) config('ai.timeout', 15))
            ->post("{$baseUrl}/chat/completions", [
                'model' => (string) config('ai.model', 'gpt-4o-mini'),
                'temperature' => 0.0,
                'max_tokens' => 200,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $query],
                ],
                ...DeepSeek::options($baseUrl),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('OpenAI search translation failed with status '.$response->status());
        }

        $content = (string) data_get($response->json(), 'choices.0.message.content', '');
        $decoded = json_decode($content, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('OpenAI search translation returned invalid JSON.');
        }

        return $decoded;
    }
}
