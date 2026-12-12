<?php

namespace App\Infrastructure;

use GuzzleHttp\Client;
use Psr\Http\Client\ClientInterface;

/**
 * Builds the PSR-18 client the OpenAI SDK uses, with hard timeouts. This file is allow-listed in
 * tests/Unit/Security/SsrfArchitectureTest.php: the destination is fixed by the SDK (api.openai.com) and never
 * derived from user input. User-supplied URLs must never reach this client; they only go through SafeFetcher.
 */
class OpenAiHttpClientFactory
{
    public static function make(int $timeoutSeconds): ClientInterface
    {
        return new Client([
            'timeout' => $timeoutSeconds,
            'connect_timeout' => min(10, $timeoutSeconds),
            'allow_redirects' => false,
            'http_errors' => false,
        ]);
    }
}
