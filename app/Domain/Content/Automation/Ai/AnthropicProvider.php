<?php

namespace App\Domain\Content\Automation\Ai;

use App\Infrastructure\BlogAiHttp;

/** Claude through the Messages API with structured output. Sampling parameters are not accepted by current models. */
final class AnthropicProvider implements Provider
{
    private const URL = 'https://api.anthropic.com/v1/messages';

    private const VERSION = '2026-10-21';

    public function __construct(private readonly BlogAiHttp $http) {}

    public function text(AiRequest $request, string $apiKey): AiResponse
    {
        $response = $this->http->post(self::URL, ['x-api-key' => $apiKey, 'anthropic-version' => self::VERSION], [
            'model' => $request->model,
            'max_tokens' => $request->maxTokens,
            'system' => $request->system,
            'messages' => [['role' => 'user', 'content' => $request->prompt]],
            'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $request->schema]],
        ]);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw AiException::fromResponse('Anthropic', $response);
        }
        $body = $response['body'];
        $text = collect((array) ($body['content'] ?? []))->where('type', 'text')->pluck('text')->implode('');

        return new AiResponse(
            $text, (int) data_get($body, 'usage.input_tokens', 0), (int) data_get($body, 'usage.output_tokens', 0),
            match ($body['stop_reason'] ?? null) {
                'refusal' => AiResponse::REFUSED,
                'max_tokens', 'model_context_window_exceeded' => AiResponse::TRUNCATED,
                default => AiResponse::OK,
            },
        );
    }

    public function image(string $model, string $prompt, string $apiKey): AiResponse
    {
        throw AiException::permanent('unsupported', 'Anthropic does not generate images. Choose OpenAI or Google Gemini for featured images.');
    }
}
