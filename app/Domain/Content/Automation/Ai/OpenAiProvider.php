<?php

namespace App\Domain\Content\Automation\Ai;

use App\Domain\Admin\Services\Settings;
use App\Infrastructure\BlogAiHttp;
use App\Infrastructure\DeepSeek;

/** The site AI: OpenAI, or the OpenAI-compatible service a Super Admin configured (`openai_base_url`). */
final class OpenAiProvider implements Provider
{
    private const BASE = 'https://api.openai.com/v1';

    public function __construct(private readonly BlogAiHttp $http, private readonly Settings $settings) {}

    public function text(AiRequest $request, string $apiKey): AiResponse
    {
        $payload = [
            'model' => $request->model,
            'messages' => [['role' => 'system', 'content' => $request->system], ['role' => 'user', 'content' => $request->prompt]],
            'max_completion_tokens' => $request->maxTokens,
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => $request->operation, 'strict' => true, 'schema' => $request->schema]],
        ];
        // DeepSeek documents only plain JSON mode, so the strict form is not tried there.
        $response = DeepSeek::isHost($this->base()) ? null : $this->send('/chat/completions', $payload, $apiKey);

        // Compatible endpoints and older models may not know strict schemas: ask for plain JSON and describe the shape.
        $message = strtolower((string) data_get($response, 'body.error.message', ''));
        if ($response === null || ($response['status'] === 400 && ($this->host() !== 'api.openai.com' || preg_match('/response_format|json_schema|max_completion_tokens|strict/', $message)))) {
            $payload += DeepSeek::options($this->base());
            unset($payload['max_completion_tokens']);
            $payload['max_tokens'] = $request->maxTokens;
            $payload['response_format'] = ['type' => 'json_object'];
            $payload['messages'][0]['content'] .= "\n\nAnswer with one JSON object that matches this JSON schema exactly:\n".json_encode($request->schema);
            $response = $this->send('/chat/completions', $payload, $apiKey);
        }
        $body = $this->ok($response);

        return new AiResponse(
            (string) data_get($body, 'choices.0.message.content', ''),
            (int) data_get($body, 'usage.prompt_tokens', 0),
            (int) data_get($body, 'usage.completion_tokens', 0),
            match (true) {
                filled(data_get($body, 'choices.0.message.refusal')), data_get($body, 'choices.0.finish_reason') === 'content_filter' => AiResponse::REFUSED,
                data_get($body, 'choices.0.finish_reason') === 'length' => AiResponse::TRUNCATED,
                default => AiResponse::OK,
            },
        );
    }

    public function image(string $model, string $prompt, string $apiKey): AiResponse
    {
        $body = $this->ok($this->send('/images/generations', [
            'model' => $model, 'prompt' => $prompt, 'size' => '1536x1024', 'quality' => 'medium', 'output_format' => 'webp',
        ], $apiKey));

        return new AiResponse(
            (string) base64_decode((string) data_get($body, 'data.0.b64_json', ''), true),
            (int) data_get($body, 'usage.input_tokens', 0), (int) data_get($body, 'usage.output_tokens', 0), images: 1,
        );
    }

    /** @return array{status: int, body: array<string, mixed>, retry_after: ?int} */
    private function send(string $path, array $payload, string $apiKey): array
    {
        return $this->http->post(rtrim($this->base(), '/').$path, ['Authorization' => 'Bearer '.$apiKey], $payload);
    }

    private function base(): string
    {
        return trim((string) ($this->settings->get('openai_base_url') ?: config('ai.openai.base_url'))) ?: self::BASE;
    }

    private function host(): string
    {
        return strtolower((string) parse_url($this->base(), PHP_URL_HOST));
    }

    /** @return array<string, mixed> */
    private function ok(array $response): array
    {
        return $response['status'] >= 200 && $response['status'] < 300 ? $response['body'] : throw AiException::fromResponse($this->host() === 'api.openai.com' ? 'OpenAI' : $this->host(), $response);
    }
}
