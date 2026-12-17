<?php

namespace App\Domain\Extraction\Screenshot;

use App\Support\Security\DnsResolver;
use App\Support\Security\FetchFailedException;
use App\Support\Security\IpGuard;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Automatic live-screenshot fallback for production/VPS environments without a local Playwright sidecar.
 *
 * 1. Runs the exact same SSRF guard (UrlNormalizer + public IP check) on the target URL.
 * 2. Tries primary capturer first (internal Playwright service if configured).
 * 3. Falls back to Microlink headless screenshot API, then WordPress mShots (1280x800).
 * Never throws: any error becomes ScreenshotResult::failed($code).
 */
class PublicFallbackScreenshotCapturer implements ScreenshotCapturer
{
    private const MAX_IMAGE_BYTES = 12 * 1024 * 1024;

    public function __construct(
        private readonly ?ScreenshotCapturer $primary,
        private readonly DnsResolver $dns,
        private readonly UrlNormalizer $normalizer = new UrlNormalizer,
        private readonly IpGuard $ipGuard = new IpGuard,
        private readonly int $timeoutSeconds = 20,
    ) {}

    public function capture(string $finalUrl): ScreenshotResult
    {
        // 1. Try primary (internal Playwright service) first when configured.
        if ($this->primary !== null && ! ($this->primary instanceof NullScreenshotCapturer)) {
            $primaryResult = $this->primary->capture($finalUrl);
            if ($primaryResult->images !== []) {
                return $primaryResult;
            }
        }

        // 2. SSRF guard: only capture public HTTP(S) URLs.
        try {
            $target = $this->normalizer->normalize($finalUrl);
            $ips = $this->dns->resolve($target->host, 2.0);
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

        $encoded = rawurlencode($target->canonical);

        // 3. Try Microlink live Chromium screenshot API (returns PNG directly via embed=screenshot.url).
        $bytes = $this->fetchImage(
            "https://api.microlink.io/?url={$encoded}&screenshot=true&meta=false&embed=screenshot.url&viewport.width=1280&viewport.height=800"
        );

        // 4. Fallback to WordPress mShots (1280x800 live browser render).
        if ($bytes === null) {
            $bytes = $this->fetchImage("https://s0.wp.com/mshots/v1/{$encoded}?w=1280&h=800");
        }

        if ($bytes === null) {
            return ScreenshotResult::failed('fallback_unavailable');
        }

        return new ScreenshotResult(['desktop' => $bytes], null);
    }

    private function fetchImage(string $endpoint): ?string
    {
        try {
            $resp = Http::timeout(min(18, max(8, $this->timeoutSeconds)))
                ->withHeaders(['User-Agent' => 'NewMicroSaaS-ScreenshotBot/1.0'])
                ->get($endpoint);

            if (! $resp->successful()) {
                return null;
            }

            $body = $resp->body();
            if ($body === '' || strlen($body) > self::MAX_IMAGE_BYTES) {
                return null;
            }

            // Must be valid PNG, JPEG, or WebP magic bytes (reject HTML error pages or tiny placeholders).
            $isPng = str_starts_with($body, "\x89PNG\r\n\x1a\n");
            $isJpeg = str_starts_with($body, "\xFF\xD8\xFF");
            $isWebp = str_starts_with($body, 'RIFF') && substr($body, 8, 4) === 'WEBP';

            if (! ($isPng || $isJpeg || $isWebp)) {
                return null;
            }

            // Reject tiny placeholder images (< 4 KB, e.g. mShots "Generating Preview..." spinner GIF/PNG).
            if (strlen($body) < 4096) {
                return null;
            }

            return $body;
        } catch (Throwable) {
            return null;
        }
    }
}
