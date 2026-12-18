<?php

namespace App\Domain\Monitoring\Services;

use App\Support\Security\FetchFailedException;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;

/**
 * One availability probe through SafeFetcher (the SSRF guard: public addresses only, pinned DNS, capped redirects and
 * body). Shared by scheduled uptime monitors and the public Uptime Checker tool.
 */
class UrlProbe
{
    /** A 2xx answer whose body we refuse to read (type/size) still proves the site is up. */
    private const REACHABLE_VIOLATIONS = ['bad_content_type', 'body_too_large'];

    /** Malformed input (not a network outcome): the tool says "invalid URL" for these instead of "down". */
    private const INVALID_INPUT = ['bad_scheme', 'userinfo', 'ip_literal', 'blocked_host', 'invalid_host', 'bad_port', 'bad_characters', 'url_too_long'];

    public function __construct(private readonly SafeFetcher $fetcher) {}

    public function probe(string $url): ProbeResult
    {
        $fetcher = $this->fetcher->withLimits(
            allowedContentTypes: ['text/html', 'application/xhtml+xml', 'text/plain', 'application/json'],
            maxBytes: 64 * 1024,
            totalTimeoutSeconds: 10,
        );

        $started = hrtime(true);
        $ms = fn () => (int) round((hrtime(true) - $started) / 1_000_000);

        try {
            $page = $fetcher->get($url);

            return new ProbeResult(true, $page->status, $ms(), null, FetchFailedException::PUBLIC_MESSAGE, false, $page->finalUrl, count($page->redirects));
        } catch (FetchFailedException $e) {
            return new ProbeResult(false, $e->status, $ms(), $e->reason, $e->publicMessage());
        } catch (UnsafeUrlException $e) {
            if (in_array($e->reason, self::REACHABLE_VIOLATIONS, true)) {
                return new ProbeResult(true, 200, $ms(), null, $e->publicMessage());
            }

            return new ProbeResult(false, null, $ms(), 'blocked:'.$e->reason, $e->publicMessage(), in_array($e->reason, self::INVALID_INPUT, true));
        } catch (\Throwable) {
            return new ProbeResult(false, null, $ms(), 'transport_error', FetchFailedException::PUBLIC_MESSAGE);
        }
    }
}
