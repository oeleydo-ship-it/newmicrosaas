<?php

namespace App\Infrastructure;

use App\Domain\Content\Automation\Ai\AiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The only outbound call of the blog automation. Destinations are the providers' constant API hosts, or the
 * OpenAI-compatible base URL a Super Admin configured; never a URL from an article, a topic or a visitor. No redirects.
 */
class BlogAiHttp
{
    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     * @return array{status: int, body: array<string, mixed>, retry_after: ?int}
     */
    public function post(string $url, array $headers, array $payload): array
    {
        try {
            $response = Http::withHeaders($headers)->acceptJson()->asJson()
                ->connectTimeout((int) config('blog.http.connect_timeout'))
                ->timeout((int) config('blog.http.timeout'))
                ->withOptions(['allow_redirects' => false])
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            // Could not even connect (DNS, refused, TLS): nothing was billed. Anything later might have been.
            $connected = ! preg_match('/cURL error (5|6|7|35)\b/', $e->getMessage());
            throw $connected
                ? AiException::transient('timeout', 'The AI provider did not answer in time.', billing: AiException::BILLING_UNKNOWN)
                : AiException::transient('unavailable', 'The AI provider could not be reached.');
        }

        $retryAfter = $response->header('Retry-After');

        return ['status' => $response->status(), 'body' => (array) $response->json(), 'retry_after' => is_numeric($retryAfter) ? (int) $retryAfter : null];
    }
}
