<?php

namespace App\Infrastructure;

use App\Domain\Extraction\Screenshot\ScreenshotServiceResponse;
use App\Domain\Extraction\Screenshot\ScreenshotServiceTransport;
use App\Domain\Extraction\Screenshot\ScreenshotServiceUnavailable;

/**
 * Talks to the internal screenshot service and nothing else. SSRF allow-list rationale (tests/Unit/Security/SsrfArchitectureTest):
 * the base URL comes ONLY from config('screenshots.service_url') (a compose-internal hostname), is validated once at
 * construction, and no user-supplied URL is ever used as a destination: the user URL travels in the JSON body to the
 * service, which applies its own SSRF controls. Redirects are never followed, environment proxies are ignored, the
 * response is size-capped.
 */
class CurlScreenshotServiceTransport implements ScreenshotServiceTransport
{
    /** Two PNG/JPEG screenshots as base64 JSON fit well inside this. */
    private const MAX_RESPONSE_BYTES = 32 * 1024 * 1024;

    private const ALLOWED_PATHS = ['/capture', '/render'];

    private readonly string $base;

    public function __construct(string $baseUrl)
    {
        $parts = parse_url($baseUrl);
        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ($parts['host'] ?? '') === ''
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('screenshots.service_url must be a plain http(s) URL without credentials.');
        }
        $this->base = rtrim($baseUrl, '/');
    }

    public function post(string $path, array $json, array $headers, int $timeoutSeconds): ScreenshotServiceResponse
    {
        if (! in_array($path, self::ALLOWED_PATHS, true)) {
            throw new \InvalidArgumentException('Unknown screenshot service path.');
        }
        $lines = ['Content-Type: application/json', 'Accept: application/json', 'Expect:'];
        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.preg_replace('/[\r\n\x00]/', '', $value);
        }

        $body = '';
        $tooBig = false;
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $this->base.$path,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($json, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_NOPROXY => '*',
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => max(1, $timeoutSeconds),
            CURLOPT_NETRC => false,
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$body, &$tooBig): int {
                if (strlen($body) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                    $tooBig = true;

                    return 0; // abort
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($tooBig) {
            return new ScreenshotServiceResponse(502, ['error' => 'response_too_large']);
        }
        if ($ok === false) {
            throw new ScreenshotServiceUnavailable($errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'unavailable');
        }
        $decoded = json_decode($body, true);

        return new ScreenshotServiceResponse($status, is_array($decoded) ? $decoded : []);
    }
}
