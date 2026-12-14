<?php

namespace App\Domain\Owner\Services;

use App\Domain\Owner\Data\VerificationResult;
use App\Domain\Owner\Models\ProductClaim;
use App\Support\Security\FetchFailedException;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;
use Throwable;

/**
 * Fetches `/.well-known/aidirectory-<token>.txt` strictly through SafeFetcher (SSRF-guarded).
 */
final class FileVerifier
{
    public function __construct(private readonly SafeFetcher $fetcher) {}

    public function verify(ProductClaim $claim): VerificationResult
    {
        $scheme = 'https';
        $productUrl = (string) ($claim->product?->website_url ?? '');
        if ($productUrl !== '' && strtolower((string) parse_url($productUrl, PHP_URL_SCHEME)) === 'http') {
            $scheme = 'http';
        }

        $url = "{$scheme}://{$claim->domain}{$claim->verificationFilePath()}";

        try {
            $response = $this->fetcher
                ->withLimits(allowedContentTypes: ['text/plain'], maxBytes: 4096, totalTimeoutSeconds: 5)
                ->get($url);
        } catch (UnsafeUrlException $e) {
            return VerificationResult::fail('Verification host blocked by security policy: '.$e->reason);
        } catch (FetchFailedException $e) {
            return VerificationResult::fail('Could not fetch verification file: '.$e->getMessage());
        } catch (Throwable $e) {
            return VerificationResult::fail('Verification file check failed: '.$e->getMessage());
        }

        if ($response->status < 200 || $response->status >= 300) {
            return VerificationResult::fail("Verification file returned HTTP {$response->status}.");
        }

        if (str_contains(trim($response->body), $claim->token)) {
            return VerificationResult::ok();
        }

        return VerificationResult::fail('Verification file did not contain the expected token.');
    }
}
