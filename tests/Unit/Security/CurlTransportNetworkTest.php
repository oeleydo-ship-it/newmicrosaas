<?php

use App\Support\Security\CurlTransport;
use App\Support\Security\FetchFailedException;
use App\Support\Security\TransportRequest;
use Tests\Support\Ssrf\ArrayLogger;
use Tests\Unit\Security\NetworkHarness;

/*
 * REAL cURL against a local PHP built-in server (group "network", excluded from the default run:
 * php artisan test --group=network). The transport is deliberately policy-free; these tests prove its mechanics:
 * CURLOPT_RESOLVE pinning (the made-up hostname below has no DNS record), Host header, abort-on-callback, decoded cap.
 */
uses()->group('network');

beforeAll(fn () => NetworkHarness::start());
afterAll(fn () => NetworkHarness::stop());

function netReq(string $path, int $timeoutMs = 5000): TransportRequest
{
    $port = NetworkHarness::$port;

    return new TransportRequest(
        url: "http://pinned.invalid-host.example:{$port}{$path}",
        scheme: 'http',
        host: 'pinned.invalid-host.example',
        port: $port,
        pinnedIp: '127.0.0.1',
        headers: ['User-Agent' => 'TestBot/1.0', 'Accept' => 'text/html'],
        timeoutMs: $timeoutMs,
        connectTimeoutMs: 2000,
    );
}

/** Mimics SafeFetcher's callbacks: collect decoded bytes up to $cap, abort beyond. */
function netRun(TransportRequest $r, int $cap = 2 * 1024 * 1024): array
{
    $size = 0;
    $aborted = false;
    $body = '';
    $res = (new CurlTransport)->send(
        $r,
        fn () => true,
        function (string $c) use (&$size, &$aborted, &$body, $cap) {
            $size += strlen($c);
            if ($size > $cap) {
                $aborted = true;

                return false;
            }
            $body .= $c;

            return true;
        },
    );

    return [$res, $body, $size, $aborted];
}

it('connects to the pinned IP (no DNS) and sends the original Host header', function () {
    [$res, $body] = netRun(netReq('/echo'));
    $seen = json_decode($body, true);

    expect($res->status)->toBe(200)
        ->and($res->primaryIp)->toBe('127.0.0.1')
        ->and($seen['host'])->toBe('pinned.invalid-host.example:'.NetworkHarness::$port)
        ->and($seen['ua'])->toBe('TestBot/1.0')
        ->and($seen['cookie'])->toBeNull()
        ->and($seen['authorization'])->toBeNull();
});

it('does not follow redirects and does not send or store cookies', function () {
    [$res] = netRun(netReq('/redirect'));
    expect($res->status)->toBe(302)->and($res->headers['location'])->toBe('http://127.0.0.2:1/echo');

    // A second request must not carry the Set-Cookie value back.
    [, $body] = netRun(netReq('/echo'));
    expect(json_decode($body, true)['cookie'])->toBeNull();
});

it('aborts a chunked body without Content-Length once over the cap', function () {
    [, , $size, $aborted] = netRun(netReq('/big'));
    expect($aborted)->toBeTrue()->and($size)->toBeLessThan(6 * 1024 * 1024);
});

it('caps DECODED bytes: a ~25 KB gzip bomb is aborted at 2 MB decoded', function () {
    [, , $size, $aborted] = netRun(netReq('/gzip-bomb'));
    expect($aborted)->toBeTrue()->and($size)->toBeLessThan(10 * 1024 * 1024);
});

it('can skip the body when the header callback returns false', function () {
    $called = false;
    $res = (new CurlTransport)->send(netReq('/echo'), fn () => false, function () use (&$called) {
        $called = true;
    });
    expect($res->status)->toBe(200)->and($called)->toBeFalse();
});

it('times out as FetchFailedException', function () {
    $r = netReq('/slow', 500);
    try {
        (new CurlTransport)->send($r, fn () => true, fn () => true);
        $this->fail('expected timeout');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('timeout');
    }
});

it('reports connection failures without leaking the URL', function () {
    $r = new TransportRequest('http://nothing.example:1/', 'http', 'nothing.example', 1, '127.0.0.1', [], 3000, 1000);
    try {
        (new CurlTransport)->send($r, fn () => true, fn () => true);
        $this->fail('expected failure');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('connect_failed')->and($e->getMessage())->not->toContain('nothing.example');
    }
});

it('keeps the raw curl_error() out of the exception message but logs it', function () {
    $logger = new ArrayLogger;
    $port = NetworkHarness::$port;
    // TLS handshake against a plain-HTTP server -> an SSL error, which maps to the generic transport_error.
    $r = new TransportRequest("https://pinned.invalid-host.example:{$port}/", 'https', 'pinned.invalid-host.example', $port, '127.0.0.1', [], 3000, 2000);
    try {
        (new CurlTransport($logger))->send($r, fn () => true, fn () => true);
        $this->fail('expected failure');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('transport_error')
            ->and($e->getMessage())->toMatch('/^Transport error \(curl \d+\)\.$/')
            ->and($e->getMessage())->not->toContain('pinned.invalid-host.example');
    }
    expect($logger->records)->toHaveCount(1)->and($logger->records[0]['context'])->toHaveKeys(['curl_errno', 'curl_error', 'host']);
});
