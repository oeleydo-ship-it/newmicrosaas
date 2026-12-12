<?php

use App\Support\Security\FetchFailedException;
use App\Support\Security\SafeFetcher;
use App\Support\Security\SystemDnsResolver;
use App\Support\Security\UnsafeUrlException;
use Tests\Unit\Security\NetworkHarness;

/*
 * Real SafeFetcher + real SystemDnsResolver + real CurlTransport (group "network", excluded by default).
 */
uses()->group('network');

beforeAll(fn () => NetworkHarness::start());
afterAll(fn () => NetworkHarness::stop());

it('REFUSES the local loopback server over the real curl path and never connects to it', function (string $host) {
    $url = "http://{$host}:".NetworkHarness::$port.'/echo';
    // Port is not allowed by default; also exercise an allow-listed port to prove the IP rules, not the port rule, stop us.
    $fetcher = app(SafeFetcher::class);

    expect(fn () => $fetcher->get($url))->toThrow(UnsafeUrlException::class);
    expect(NetworkHarness::hits())->toBe([]);
})->with(['127.0.0.1', 'localhost', '2130706433', '0x7f.0.0.1', '[::1]', '127.1']);

it('refuses loopback even when the port allow-list admits the test server port', function () {
    $normalizer = new App\Support\Security\UrlNormalizer(allowedPorts: [80, 443, NetworkHarness::$port]);
    $fetcher = new SafeFetcher(new SystemDnsResolver, new App\Support\Security\CurlTransport, $normalizer);

    foreach (['127.0.0.1', 'localhost'] as $host) {
        expect(fn () => $fetcher->get("http://{$host}:".NetworkHarness::$port.'/echo'))->toThrow(UnsafeUrlException::class);
    }
    expect(NetworkHarness::hits())->toBe([]);
});

it('refuses a real public hostname that resolves to loopback (skips if offline)', function () {
    $ips = (new SystemDnsResolver)->resolve('localtest.me');
    if ($ips === []) {
        $this->markTestSkipped('No DNS available.');
    }
    $normalizer = new App\Support\Security\UrlNormalizer(allowedPorts: [80, 443, NetworkHarness::$port]);
    $fetcher = new SafeFetcher(new SystemDnsResolver, new App\Support\Security\CurlTransport, $normalizer);

    expect(fn () => $fetcher->get('http://localtest.me:'.NetworkHarness::$port.'/echo'))->toThrow(UnsafeUrlException::class);
    expect(NetworkHarness::hits())->toBe([]);
});

it('fetches a real public page when outbound network exists (skips if offline)', function () {
    $fetcher = app(SafeFetcher::class);
    try {
        $page = $fetcher->get('https://example.com/');
    } catch (FetchFailedException $e) {
        $this->markTestSkipped('Outbound network unavailable: '.$e->reason);
    }
    expect($page->status)->toBe(200)->and($page->contentType)->toBe('text/html')->and($page->body)->toContain('Example Domain');
});
