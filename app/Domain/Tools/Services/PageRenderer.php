<?php

namespace App\Domain\Tools\Services;

use App\Domain\Extraction\Screenshot\ScreenshotServiceTransport;
use App\Support\Security\DnsResolver;
use App\Support\Security\IpGuard;
use App\Support\Security\UrlNormalizer;
use Throwable;

/**
 * The HTML of a page after its JavaScript ran, from the isolated screenshot browser (docs/SCREENSHOTS.md). The URL is
 * normalized and every DNS answer must be public before the service is called; the service and its egress proxy
 * repeat the check for each browser request.
 *
 * Never throws: null means "no rendered version", and callers carry on with the plain HTML. Only queue workers can
 * reach the service, so call it from jobs.
 */
class PageRenderer
{
    private const MAX_HTML_BYTES = 4 * 1024 * 1024;

    public function __construct(
        private readonly DnsResolver $dns,
        private readonly UrlNormalizer $normalizer = new UrlNormalizer,
        private readonly IpGuard $ipGuard = new IpGuard,
    ) {}

    public function enabled(): bool
    {
        return config('screenshots.driver') === 'http' && filled(config('screenshots.service_url')) && filled(config('screenshots.token'));
    }

    public function render(string $url): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        try {
            $target = $this->normalizer->normalize($url);
            $ips = $this->dns->resolve($target->host, 2.0);
            if ($ips === []) {
                return null;
            }
            foreach ($ips as $ip) {
                if (! $this->ipGuard->isPublic($ip)) {
                    return null;
                }
            }

            $response = app(ScreenshotServiceTransport::class)->post(
                '/render',
                ['url' => $target->canonical, 'viewport' => 'desktop', 'request_id' => bin2hex(random_bytes(8))],
                ['X-Screenshot-Token' => (string) config('screenshots.token')],
                (int) config('screenshots.timeout', 30),
            );
        } catch (Throwable) {
            return null;
        }

        $html = $response->status === 200 ? ($response->body['html'] ?? null) : null;

        return is_string($html) && $html !== '' && strlen($html) <= self::MAX_HTML_BYTES ? $html : null;
    }
}
