<?php

namespace App\Domain\Extraction\Screenshot;

use App\Support\Security\DnsResolver;
use App\Support\Security\FetchFailedException;
use App\Support\Security\IpGuard;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Throwable;

/**
 * Calls the internal Playwright service (screenshot-service/). Layer (b) of the SSRF defence: the URL is normalized and
 * its DNS answers must ALL be public addresses before the service is called at all. The service repeats the check for
 * every browser request and the egress proxy enforces it on the wire (docs/SCREENSHOTS.md).
 *
 * Never throws: every failure becomes ScreenshotResult::failed($code) so extraction carries on without a screenshot.
 */
class HttpScreenshotCapturer implements ScreenshotCapturer
{
    private const MAX_IMAGE_BYTES = 12 * 1024 * 1024;

    public function __construct(
        private readonly ScreenshotServiceTransport $transport,
        private readonly DnsResolver $dns,
        private readonly UrlNormalizer $normalizer = new UrlNormalizer,
        private readonly IpGuard $ipGuard = new IpGuard,
        private readonly string $token = '',
        private readonly int $timeoutSeconds = 30,
    ) {}

    public function capture(string $finalUrl): ScreenshotResult
    {
        if ($this->token === '') {
            return ScreenshotResult::failed('not_configured');
        }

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

        try {
            $response = $this->transport->post(
                '/capture',
                ['url' => $target->canonical, 'viewport' => 'both', 'request_id' => bin2hex(random_bytes(8))],
                ['X-Screenshot-Token' => $this->token],
                $this->timeoutSeconds,
            );
        } catch (ScreenshotServiceUnavailable $e) {
            return ScreenshotResult::failed($e->reason === 'timeout' ? 'service_timeout' : 'service_unavailable');
        } catch (Throwable) {
            return ScreenshotResult::failed('service_error');
        }

        return $response->status === 200 ? $this->parse($response->body) : ScreenshotResult::failed($this->errorFor($response));
    }

    private function errorFor(ScreenshotServiceResponse $r): string
    {
        if (in_array($r->status, [401, 403], true)) {
            return 'service_unauthorized';
        }
        if ($r->status === 429) {
            return 'service_busy';
        }
        $code = $r->body['error'] ?? null;
        if (is_string($code) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $code)) {
            return $code;
        }

        return $r->status >= 500 ? 'service_error' : 'service_rejected';
    }

    /** @param array<string, mixed> $body */
    private function parse(array $body): ScreenshotResult
    {
        $shots = $body['screenshots'] ?? null;
        if (! is_array($shots)) {
            return ScreenshotResult::failed('invalid_response');
        }
        $images = [];
        $invalid = false;
        foreach (['desktop', 'mobile'] as $viewport) {
            if (! array_key_exists($viewport, $shots)) {
                continue;
            }
            $bytes = is_array($shots[$viewport]) && is_string($shots[$viewport]['data'] ?? null) ? base64_decode($shots[$viewport]['data'], true) : false;
            if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_IMAGE_BYTES
                || ! (str_starts_with($bytes, "\x89PNG\r\n\x1a\n") || str_starts_with($bytes, "\xFF\xD8\xFF"))) {
                $invalid = true;

                continue;
            }
            $images[$viewport] = $bytes;
        }

        $error = null;
        $errors = $body['errors'] ?? null;
        if (is_array($errors) && $errors !== []) {
            $viewport = array_key_first($errors);
            $code = is_string($errors[$viewport]) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $errors[$viewport]) ? $errors[$viewport] : 'capture_failed';
            $error = $images === [] ? $code : (is_string($viewport) ? "{$viewport}:{$code}" : $code);
        }
        if ($invalid && $images === []) {
            $error = 'invalid_response';
        } elseif ($invalid && $error === null) {
            $error = 'partial:invalid_response';
        }
        if ($images === [] && $error === null) {
            $error = 'invalid_response';
        }

        return new ScreenshotResult($images, $error);
    }
}
