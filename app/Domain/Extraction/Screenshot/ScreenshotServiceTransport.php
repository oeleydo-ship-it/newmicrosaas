<?php

namespace App\Domain\Extraction\Screenshot;

/**
 * POSTs JSON to the internal screenshot service. The base URL is fixed by configuration, never by user input
 * (see docs/SCREENSHOTS.md). The only implementation is app/Infrastructure/CurlScreenshotServiceTransport.php.
 */
interface ScreenshotServiceTransport
{
    /**
     * @param  array<string, mixed>  $json
     * @param  array<string, string>  $headers
     *
     * @throws ScreenshotServiceUnavailable
     */
    public function post(string $path, array $json, array $headers, int $timeoutSeconds): ScreenshotServiceResponse;
}
