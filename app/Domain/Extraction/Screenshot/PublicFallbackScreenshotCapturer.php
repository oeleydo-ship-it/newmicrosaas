<?php

namespace App\Domain\Extraction\Screenshot;

use App\Support\Security\DnsResolver;
use App\Support\Security\FetchFailedException;
use App\Support\Security\IpGuard;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resilient multi-provider live screenshot capturer for production/VPS environments.
 *
 * Supported providers (configured in Superadmin Settings -> AI & Screenshots):
 *  - auto (default, no API key required): Playwright (if running) -> Microlink -> Thum.io -> WordPress mShots
 *  - apiflash: ApiFlash.com Chrome screenshot API (requires screenshot_api_key)
 *  - screenshotone: ScreenshotOne.com API (requires screenshot_api_key)
 *  - microlink: Microlink.io API (optional screenshot_api_key for Pro quota)
 *  - playwright: Self-hosted Playwright sidecar only
 *
 * Never throws: any error becomes ScreenshotResult::failed($code).
 */
class PublicFallbackScreenshotCapturer implements ScreenshotCapturer
{
    private const MAX_IMAGE_BYTES = 12 * 1024 * 1024;

    public ?string $lastProviderUsed = null;

    public function __construct(
        private readonly ?ScreenshotCapturer $primary,
        private readonly DnsResolver $dns,
        private readonly UrlNormalizer $normalizer = new UrlNormalizer,
        private readonly IpGuard $ipGuard = new IpGuard,
        private readonly int $timeoutSeconds = 25,
    ) {}

    public function capture(string $finalUrl): ScreenshotResult
    {
        $this->lastProviderUsed = null;
        $provider = (string) config('screenshots.provider', 'auto');
        $apiKey = trim((string) config('screenshots.api_key', ''));

        // 1. Try primary (internal Playwright service) first when configured.
        if (in_array($provider, ['auto', 'playwright'], true) && $this->primary !== null && ! ($this->primary instanceof NullScreenshotCapturer)) {
            $primaryResult = $this->primary->capture($finalUrl);
            if ($primaryResult->images !== []) {
                $this->lastProviderUsed = 'playwright';

                return $primaryResult;
            }
            if ($provider === 'playwright') {
                return $primaryResult;
            }
        }

        // 2. SSRF guard: only capture public HTTP(S) URLs.
        try {
            $target = $this->normalizer->normalize($finalUrl);
            $ips = $this->dns->resolve($target->host, 3.0);
        } catch (UnsafeUrlException) {
            return ScreenshotResult::failed('unsafe_url');
        } catch (FetchFailedException) {
            return ScreenshotResult::failed('dns_failed');
        }

        if ($ips === []) {
            return ScreenshotResult::failed('unsafe_url');
        }
        foreach ($ips as $ip) {
            if (! $this->ipGuard->isPublic($ip)) {
                return ScreenshotResult::failed('unsafe_url');
            }
        }

        $canonical = $target->canonical;
        $encoded = rawurlencode($canonical);

        // 3. Dedicated paid/keyed API provider when explicitly selected.
        if ($provider === 'apiflash' && $apiKey !== '') {
            $bytes = $this->fetchImage(
                "https://api.apiflash.com/v1/urltoimage?access_key=".rawurlencode($apiKey)."&url={$encoded}&width=1280&height=800&format=png&fresh=true&response_type=image"
            );
            if ($bytes !== null) {
                $this->lastProviderUsed = 'apiflash';

                return new ScreenshotResult(['desktop' => $bytes], null);
            }
        }

        if ($provider === 'screenshotone' && $apiKey !== '') {
            $bytes = $this->fetchImage(
                "https://api.screenshotone.com/take?access_key=".rawurlencode($apiKey)."&url={$encoded}&viewport_width=1280&viewport_height=800&format=png&block_ads=true&block_cookie_banners=true"
            );
            if ($bytes !== null) {
                $this->lastProviderUsed = 'screenshotone';

                return new ScreenshotResult(['desktop' => $bytes], null);
            }
        }

        // 4. Microlink live Chromium screenshot API (supports optional Pro x-api-key header).
        if (in_array($provider, ['auto', 'microlink'], true)) {
            $headers = $apiKey !== '' ? ['x-api-key' => $apiKey] : [];
            $bytes = $this->fetchImage(
                "https://api.microlink.io/?url={$encoded}&screenshot=true&meta=false&embed=screenshot.url&viewport.width=1280&viewport.height=800",
                $headers
            );
            if ($bytes !== null) {
                $this->lastProviderUsed = 'microlink';

                return new ScreenshotResult(['desktop' => $bytes], null);
            }
        }

        // 5. Thum.io live browser screenshot fallback (no API key required).
        if ($provider === 'auto') {
            $bytes = $this->fetchImage("https://image.thum.io/get/width/1280/crop/800/noanimate/{$canonical}");
            if ($bytes !== null) {
                $this->lastProviderUsed = 'thum.io';

                return new ScreenshotResult(['desktop' => $bytes], null);
            }
        }

        // 6. WordPress mShots fallback (with one 3s retry when mShots is still rendering a cold URL).
        if ($provider === 'auto') {
            $mshotsUrl = "https://s0.wp.com/mshots/v1/{$encoded}?w=1280&h=800";
            $bytes = $this->fetchImage($mshotsUrl, [], rejectMshotsPlaceholder: true);
            if ($bytes === null) {
                usleep(3_000_000);
                $bytes = $this->fetchImage($mshotsUrl, [], rejectMshotsPlaceholder: true);
            }
            if ($bytes !== null) {
                $this->lastProviderUsed = 'mshots';

                return new ScreenshotResult(['desktop' => $bytes], null);
            }
        }

        Log::warning('All screenshot capture providers failed.', [
            'url' => $canonical,
            'provider' => $provider,
        ]);

        return ScreenshotResult::failed('fallback_unavailable');
    }

    /** @param array<string, string> $extraHeaders */
    private function fetchImage(string $endpoint, array $extraHeaders = [], bool $rejectMshotsPlaceholder = false): ?string
    {
        try {
            $resp = Http::timeout(min(25, max(12, $this->timeoutSeconds)))
                ->withHeaders(array_merge(['User-Agent' => 'NewMicroSaaS-ScreenshotBot/1.0'], $extraHeaders))
                ->get($endpoint);

            if (! $resp->successful()) {
                return null;
            }

            $body = $resp->body();
            if ($body === '' || strlen($body) > self::MAX_IMAGE_BYTES) {
                return null;
            }

            // Must be valid PNG, JPEG, or WebP magic bytes (reject HTML error pages or GIF spinners).
            $isPng = str_starts_with($body, "\x89PNG\r\n\x1a\n");
            $isJpeg = str_starts_with($body, "\xFF\xD8\xFF");
            $isWebp = str_starts_with($body, 'RIFF') && substr($body, 8, 4) === 'WEBP';

            if (! ($isPng || $isJpeg || $isWebp)) {
                return null;
            }

            // Reject tiny placeholder images (< 4 KB; mShots "Generating Preview..." is ~10-12 KB PNG/GIF).
            $minBytes = $rejectMshotsPlaceholder ? 15000 : 4096;
            if (strlen($body) < $minBytes) {
                return null;
            }

            return $body;
        } catch (Throwable) {
            return null;
        }
    }
}
