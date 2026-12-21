<?php

namespace App\Domain\Content\Automation\Ai;

use App\Infrastructure\BlogAiHttp;

final class GeminiProvider implements Provider
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

    public function __construct(private readonly BlogAiHttp $http) {}

    public function text(AiRequest $request, string $apiKey): AiResponse
    {
        $body = $this->generate($request->model, $apiKey, [
            'systemInstruction' => ['parts' => [['text' => $request->system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $request->prompt]]]],
            'generationConfig' => [
                'maxOutputTokens' => $request->maxTokens,
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => $request->schema,
            ],
        ]);

        return $this->response($body, collect((array) data_get($body, 'candidates.0.content.parts', []))
            ->reject(fn ($p) => ! empty($p['thought']))->pluck('text')->implode(''));
    }

    public function image(string $model, string $prompt, string $apiKey): AiResponse
    {
        $body = $this->generate($model, $apiKey, [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => ['responseModalities' => ['IMAGE'], 'imageConfig' => ['aspectRatio' => '16:9']],
        ]);
        $data = collect((array) data_get($body, 'candidates.0.content.parts', []))->pluck('inlineData.data')->filter()->last();

        return $this->response($body, (string) base64_decode((string) $data, true), 1);
    }

    /** @return array<string, mixed> */
    private function generate(string $model, string $apiKey, array $payload): array
    {
        $response = $this->http->post(self::BASE.rawurlencode($model).':generateContent', ['x-goog-api-key' => $apiKey], $payload);

        return $response['status'] >= 200 && $response['status'] < 300 ? $response['body'] : throw AiException::fromResponse('Google Gemini', $response);
    }

    private function response(array $body, string $content, int $images = 0): AiResponse
    {
        $finish = (string) data_get($body, 'candidates.0.finishReason', '');

        return new AiResponse(
            $content,
            (int) data_get($body, 'usageMetadata.promptTokenCount', 0),
            // Thinking is billed as output.
            (int) data_get($body, 'usageMetadata.candidatesTokenCount', 0) + (int) data_get($body, 'usageMetadata.thoughtsTokenCount', 0),
            match (true) {
                $finish === 'MAX_TOKENS' => AiResponse::TRUNCATED,
                filled(data_get($body, 'promptFeedback.blockReason')), in_array($finish, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'RECITATION', 'SPII', 'IMAGE_SAFETY'], true) => AiResponse::REFUSED,
                default => AiResponse::OK,
            },
            $images,
        );
    }
}
