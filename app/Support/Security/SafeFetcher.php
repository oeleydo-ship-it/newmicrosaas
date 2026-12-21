<?php

namespace App\Support\Security;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The only sanctioned way to make an outbound HTTP request to a user-supplied URL. See docs/SECURITY-SSRF.md.
 *
 * Per hop: normalize the URL (strict grammar, no IP literals) -> resolve DNS ourselves -> require EVERY returned
 * A/AAAA record to be a public address -> pin the connection to the first validated address (the transport connects
 * to that IP only, keeping the hostname for Host/SNI) -> inspect headers before reading the body -> stream the decoded
 * body under a hard byte cap. Redirects are followed manually (max 5), each one going through the full pipeline again.
 */
class SafeFetcher
{
    public const MAX_BODY_BYTES = 2 * 1024 * 1024;

    public const MAX_REDIRECTS = 5;

    public const TOTAL_TIMEOUT_SECONDS = 10;

    public const CONNECT_TIMEOUT_SECONDS = 5;

    public const DNS_TIMEOUT_SECONDS = 2.0;

    public const DEFAULT_CONTENT_TYPES = ['text/html', 'application/xhtml+xml'];

    private const REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    /** @var list<string> */
    private array $allowedContentTypes;

    private LoggerInterface $logger;

    /** @var callable(): float */
    private $clock;

    /**
     * @param  list<string>|null  $allowedContentTypes  media types the caller accepts; null = text/html + application/xhtml+xml
     * @param  (callable(): float)|null  $clock  seconds; injectable for tests
     */
    public function __construct(
        private readonly DnsResolver $dns,
        private readonly HttpTransport $transport,
        private readonly UrlNormalizer $normalizer = new UrlNormalizer,
        private readonly IpGuard $ipGuard = new IpGuard,
        ?LoggerInterface $logger = null,
        ?array $allowedContentTypes = null,
        ?callable $clock = null,
        private readonly int $maxBytes = self::MAX_BODY_BYTES,
        private readonly int $maxRedirects = self::MAX_REDIRECTS,
        private readonly int $totalTimeoutSeconds = self::TOTAL_TIMEOUT_SECONDS,
    ) {
        $this->logger = $logger ?? new NullLogger;
        $this->allowedContentTypes = array_map('strtolower', $allowedContentTypes ?? self::DEFAULT_CONTENT_TYPES);
        // Monotonic by default: hrtime is unaffected by system clock steps (NTP, manual changes).
        $this->clock = $clock ?? fn (): float => hrtime(true) / 1_000_000_000;
    }

    /**
     * A fetcher with the same DNS/transport/IP policy but different caps (e.g. image types, 2MB, a shorter deadline).
     * The SSRF checks cannot be loosened this way: only the accepted content types, body size and total time change,
     * and the time can only shrink.
     *
     * @param  list<string>|null  $allowedContentTypes
     */
    public function withLimits(?array $allowedContentTypes = null, ?int $maxBytes = null, ?int $totalTimeoutSeconds = null): self
    {
        return new self(
            $this->dns, $this->transport, $this->normalizer, $this->ipGuard, $this->logger,
            $allowedContentTypes ?? $this->allowedContentTypes, $this->clock,
            $maxBytes === null ? $this->maxBytes : min($maxBytes, $this->maxBytes),
            $this->maxRedirects,
            $totalTimeoutSeconds === null ? $this->totalTimeoutSeconds : max(1, min($totalTimeoutSeconds, $this->totalTimeoutSeconds)),
        );
    }

    /**
     * @throws UnsafeUrlException policy violation (see ->reason)
     * @throws FetchFailedException network failure, timeout or non-2xx final response
     */
    public function get(string $url): FetchedPage
    {
        try {
            return $this->fetch($url);
        } catch (UnsafeUrlException $e) {
            // Reason and host only: never the path, query, or any body.
            $this->logger->warning('Blocked outbound fetch', ['reason' => $e->reason, 'host' => $e->host]);

            throw $e;
        }
    }

    private function fetch(string $url): FetchedPage
    {
        $deadline = ($this->clock)() + $this->totalTimeoutSeconds;
        $redirects = [];
        $current = $url;
        $previousScheme = null;

        for ($hop = 0; $hop <= $this->maxRedirects; $hop++) {
            $isRedirect = $hop > 0;
            $target = $this->normalizeHop($current, $isRedirect);

            if ($previousScheme === 'https' && $target->scheme === 'http') {
                throw new UnsafeUrlException('Refusing https to http downgrade.', 'https_downgrade', $target->host);
            }

            // The deadline covers DNS too: each lookup is capped at min(2s, remaining budget).
            $budget = $deadline - ($this->clock)();
            if ($budget <= 0) {
                throw new FetchFailedException('Total fetch time exceeded.', 'timeout');
            }
            $pinnedIp = $this->resolveAndPin($target->host, $isRedirect, min(self::DNS_TIMEOUT_SECONDS, $budget));

            $remaining = $deadline - ($this->clock)();
            if ($remaining <= 0) {
                throw new FetchFailedException('Total fetch time exceeded.', 'timeout');
            }
            $timeoutMs = max(1, (int) floor(min($remaining, $this->totalTimeoutSeconds) * 1000));
            $connectMs = min($timeoutMs, self::CONNECT_TIMEOUT_SECONDS * 1000);

            $request = new TransportRequest(
                url: $target->canonical,
                scheme: $target->scheme,
                host: $target->host,
                port: $target->port,
                pinnedIp: $pinnedIp,
                headers: $this->requestHeaders(),
                timeoutMs: $timeoutMs,
                connectTimeoutMs: $connectMs,
            );

            $violation = null;
            $mediaType = '';
            $location = null;
            $body = '';
            $size = 0;
            $max = $this->maxBytes;
            $allowed = $this->allowedContentTypes;

            $onHeaders = function (int $status, array $headers) use (&$violation, &$mediaType, &$location, $max, $allowed): bool {
                if (in_array($status, self::REDIRECT_STATUSES, true)) {
                    $location = $headers['location'] ?? null;

                    return false;
                }
                if ($status < 200 || $status > 299) {
                    return false;
                }
                $mediaType = strtolower(trim(explode(';', $headers['content-type'] ?? '', 2)[0]));
                if (! in_array($mediaType, $allowed, true)) {
                    $violation = 'bad_content_type';

                    return false;
                }
                $declared = trim($headers['content-length'] ?? '');
                if ($declared !== '' && ctype_digit($declared) && (int) $declared > $max) {
                    $violation = 'body_too_large';

                    return false;
                }

                return true;
            };
            $onChunk = function (string $chunk) use (&$violation, &$body, &$size, $max): bool {
                $size += strlen($chunk);
                if ($size > $max) {
                    $violation = 'body_too_large';

                    return false;
                }
                $body .= $chunk;

                return true;
            };

            $result = $this->transport->send($request, $onHeaders, $onChunk);

            // Defence in depth: the socket must have gone to the address we validated.
            if ($result->primaryIp !== null && ! $this->sameAddress($result->primaryIp, $pinnedIp)) {
                throw new UnsafeUrlException('Connected to an address other than the validated one.', 'pin_mismatch', $target->host);
            }
            if ($violation !== null) {
                throw new UnsafeUrlException("Response rejected: {$violation}.", $violation, $target->host);
            }

            $status = $result->status;
            if (in_array($status, self::REDIRECT_STATUSES, true)) {
                if ($location === null || trim($location) === '') {
                    throw new FetchFailedException('Redirect without Location header.', 'bad_redirect', $status);
                }
                if ($hop >= $this->maxRedirects) {
                    throw new UnsafeUrlException('Too many redirects.', 'too_many_redirects', $target->host);
                }
                $redirects[] = $target->canonical;
                $current = $this->resolveLocation($target->canonical, trim($location), $target->host);
                $previousScheme = $target->scheme;

                continue;
            }
            if ($status < 200 || $status > 299) {
                throw new FetchFailedException("Remote responded with HTTP {$status}.", 'http_status', $status);
            }

            return new FetchedPage($target->canonical, $status, $mediaType, $body, $redirects, $result->headers);
        }

        // Unreachable: the final hop either returns or throws above.
        throw new UnsafeUrlException('Too many redirects.', 'too_many_redirects');
    }

    private function normalizeHop(string $url, bool $isRedirect): NormalizedUrl
    {
        try {
            return $this->normalizer->normalize($url);
        } catch (UnsafeUrlException $e) {
            if ($isRedirect && in_array($e->reason, ['ip_literal', 'blocked_host'], true)) {
                throw $e->withReason('redirect_to_private');
            }

            throw $e;
        }
    }

    /** Resolve once, require every address to be public, return the first one to pin to. */
    private function resolveAndPin(string $host, bool $isRedirect, float $timeout): string
    {
        $ips = array_values(array_unique($this->dns->resolve($host, $timeout)));
        if ($ips === []) {
            throw new FetchFailedException('DNS resolution failed.', 'dns_failed');
        }
        foreach ($ips as $ip) {
            // E2E-only exception (never active outside local/testing): see FetchAllowList.
            if (! $this->ipGuard->isPublic($ip) && ! (FetchAllowList::permits($host) && $this->ipGuard->isPrivateLan($ip))) {
                throw new UnsafeUrlException(
                    'Host resolves to a non-public address.',
                    $isRedirect ? 'redirect_to_private' : 'private_ip',
                    $host,
                );
            }
        }

        return $ips[0];
    }

    /** @return array<string, string> */
    private function requestHeaders(): array
    {
        $ua = config('app.name').'Bot/1.0 (+'.config('app.url').')';

        return [
            'User-Agent' => preg_replace('/[\x00-\x1f\x7f]/', '', $ua),
            'Accept' => implode(',', $this->allowedContentTypes),
        ];
    }

    private function sameAddress(string $a, string $b): bool
    {
        $pa = @inet_pton($a);
        $pb = @inet_pton($b);

        return $pa !== false && $pb !== false && $pa === $pb;
    }

    /**
     * Resolve a Location header against the URL that produced it (RFC 3986 section 5.2, simplified).
     * The result is NOT trusted: it goes through the normalizer, DNS and IP checks like any other URL.
     */
    private function resolveLocation(string $baseCanonical, string $location, string $host): string
    {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $location)) {
            throw new UnsafeUrlException('Redirect target contains forbidden characters.', 'bad_redirect', $host);
        }
        if (preg_match('/^[A-Za-z][A-Za-z0-9+.\-]*:/', $location)) {
            return $location;
        }
        $base = parse_url($baseCanonical);
        $scheme = $base['scheme'];
        $authority = $base['host'].(isset($base['port']) ? ':'.$base['port'] : '');
        $basePath = $base['path'] ?? '/';

        if (str_starts_with($location, '//')) {
            return $scheme.':'.$location;
        }
        if (str_starts_with($location, '#')) {
            return $baseCanonical;
        }
        if (str_starts_with($location, '?')) {
            return $scheme.'://'.$authority.$basePath.$location;
        }
        $merged = str_starts_with($location, '/')
            ? $location
            : substr($basePath, 0, (int) strrpos($basePath, '/') + 1).$location;

        $rest = '';
        if (($cut = strcspn($merged, '?#')) < strlen($merged)) {
            $rest = substr($merged, $cut);
            $merged = substr($merged, 0, $cut);
        }

        return $scheme.'://'.$authority.$this->removeDotSegments($merged).$rest;
    }

    private function removeDotSegments(string $path): string
    {
        $segments = explode('/', $path);
        $out = [];
        $count = count($segments);
        foreach ($segments as $i => $segment) {
            if ($i === 0) {
                continue; // leading empty segment of an absolute path
            }
            $last = $i === $count - 1;
            if ($segment === '.') {
                if ($last) {
                    $out[] = '';
                }

                continue;
            }
            if ($segment === '..') {
                array_pop($out);
                if ($last) {
                    $out[] = '';
                }

                continue;
            }
            $out[] = $segment;
        }

        return '/'.implode('/', $out);
    }
}
