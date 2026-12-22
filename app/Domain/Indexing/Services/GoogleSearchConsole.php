<?php

namespace App\Domain\Indexing\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Submits the sitemap through the Search Console API, signed in as the site owner's service account.
 * Google has no supported way to announce single blog, product or forum pages: the sitemap ping was retired in 2023
 * and the Indexing API is only for job postings and livestreams.
 * https://developers.google.com/webmaster-tools/v1/sitemaps/submit
 */
class GoogleSearchConsole
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API = 'https://www.googleapis.com/webmasters/v3/sites/';

    private const SCOPE = 'https://www.googleapis.com/auth/webmasters';

    public function __construct(private readonly IndexingSettings $settings) {}

    /** @throws SubmissionFailed */
    public function submitSitemap(string $sitemapUrl): int
    {
        $property = (string) $this->settings->googleProperty();
        try {
            $response = Http::timeout(20)->connectTimeout(5)->withoutRedirecting()->withToken($this->accessToken())
                ->send('PUT', self::API.rawurlencode($property).'/sitemaps/'.rawurlencode($sitemapUrl));
        } catch (ConnectionException) {
            throw new SubmissionFailed('Google could not be reached.', temporary: true);
        }
        if ($response->successful()) {
            return $response->status();
        }

        $reason = (string) $response->json('error.errors.0.reason');
        throw SubmissionFailed::answer($response->status(), $response->header('Retry-After'), match (true) {
            $reason === 'accessNotConfigured' => 'The Search Console API is not switched on in your Google Cloud project (403).',
            in_array($response->status(), [401, 403], true) => 'Google refused access ('.$response->status().'). Add the service account to the Search Console property with Full permission, and check the property name. '.self::detail($response),
            $response->status() === 404 => "Google does not know the property {$property} for this account (404).",
            default => "Google answered with an error ({$response->status()}). ".self::detail($response),
        }, temporary: in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded', 'dailyLimitExceeded'], true));
    }

    /** OAuth 2.0 for service accounts: a signed statement is exchanged for a short-lived token. */
    private function accessToken(): string
    {
        $credentials = $this->settings->googleCredentials();
        $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $unsigned = $encode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$encode((string) json_encode([
            'iss' => $credentials['client_email'] ?? '', 'scope' => self::SCOPE, 'aud' => self::TOKEN_URL, 'iat' => time(), 'exp' => time() + 600,
        ], JSON_UNESCAPED_SLASHES));
        $signature = '';
        if ($credentials === null || ! @openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new SubmissionFailed('The saved Google key cannot be used. Paste the JSON key again.', temporary: false);
        }

        $response = Http::timeout(20)->connectTimeout(5)->withoutRedirecting()->asForm()->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned.'.'.$encode($signature),
        ]);
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw SubmissionFailed::answer($response->status(), $response->header('Retry-After'), "Google did not accept the service account key ({$response->status()}). It may have been deleted or switched off.");
        }

        return $token;
    }

    private static function detail(Response $response): string
    {
        $message = $response->json('error.message');

        return is_string($message) ? 'Google says: '.mb_substr($message, 0, 200) : '';
    }
}
