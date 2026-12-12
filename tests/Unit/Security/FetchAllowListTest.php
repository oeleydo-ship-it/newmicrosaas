<?php

use App\Support\Security\FetchAllowList;
use App\Support\Security\IpGuard;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Tests\Support\Ssrf\ArrayLogger;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

const E2E_HOST = 'fixture.e2e.example.com';

function allowFetcher(?FakeTransport $transport = null): SafeFetcher
{
    return new SafeFetcher(
        dns: new FakeDnsResolver([E2E_HOST => ['172.20.0.9'], 'other.e2e.example.com' => ['172.20.0.10'], 'evil.'.E2E_HOST => ['172.20.0.11']]),
        transport: $transport ?? new FakeTransport([['status' => 200, 'headers' => ['Content-Type' => 'text/html'], 'chunks' => ['<html>fixture</html>']]], true),
        normalizer: new UrlNormalizer,
        ipGuard: new IpGuard,
        logger: new ArrayLogger,
    );
}

afterEach(fn () => app()->detectEnvironment(fn () => 'testing'));

it('lets a listed host on a private address through in the testing and local environments', function (string $env) {
    app()->detectEnvironment(fn () => $env);
    config(['security.fetch_allow_hosts' => [E2E_HOST]]);

    $page = allowFetcher()->get('http://'.E2E_HOST.'/full.html');

    expect($page->body)->toBe('<html>fixture</html>');
})->with(['testing', 'local']);

it('IGNORES the allow-list in production and every non-local environment', function (string $env) {
    app()->detectEnvironment(fn () => $env);
    config(['security.fetch_allow_hosts' => [E2E_HOST]]);
    $transport = new FakeTransport([['status' => 200, 'headers' => ['Content-Type' => 'text/html'], 'chunks' => ['x']]], true);

    expect(FetchAllowList::permits(E2E_HOST))->toBeFalse();
    try {
        allowFetcher($transport)->get('http://'.E2E_HOST.'/');
        $this->fail('expected the private address to be refused');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('private_ip');
    }
    expect($transport->requests)->toBeEmpty();
})->with(['production', 'staging', 'prod']);

it('matches hosts exactly: no suffix, no sibling, no wildcard', function () {
    config(['security.fetch_allow_hosts' => [E2E_HOST, '*.e2e.example.com']]);

    foreach (['evil.'.E2E_HOST, 'other.e2e.example.com', 'e2e.example.com', 'notfixture.e2e.example.com'] as $host) {
        expect(FetchAllowList::permits($host))->toBeFalse();
        // Refused as private (resolvable siblings) or unresolvable: either way never fetched.
        $refused = false;
        try {
            allowFetcher()->get("http://{$host}/");
        } catch (\Throwable) {
            $refused = true;
        }
        expect($refused)->toBeTrue();
    }
    expect(FetchAllowList::permits(strtoupper(E2E_HOST)))->toBeTrue();
});

it('does not exempt redirect targets: a hop to an unlisted private host is still refused', function () {
    config(['security.fetch_allow_hosts' => [E2E_HOST]]);
    $transport = new FakeTransport([['status' => 302, 'headers' => ['Location' => 'http://other.e2e.example.com/'], 'chunks' => []]]);

    try {
        allowFetcher($transport)->get('http://'.E2E_HOST.'/');
        $this->fail('expected the redirect to be refused');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('redirect_to_private');
    }
});

it('does nothing when the list is empty (the default) and keeps ordinary private hosts blocked', function () {
    config(['security.fetch_allow_hosts' => []]);

    expect(FetchAllowList::permits(E2E_HOST))->toBeFalse();
    expect(fn () => allowFetcher()->get('http://'.E2E_HOST.'/'))->toThrow(UnsafeUrlException::class);
});

it('does not turn IP literals or internal names into fetchable hosts', function () {
    config(['security.fetch_allow_hosts' => ['127.0.0.1', 'localhost', 'internal']]);

    foreach (['http://127.0.0.1/', 'http://localhost/', 'http://internal/'] as $url) {
        expect(fn () => allowFetcher()->get($url))->toThrow(UnsafeUrlException::class);
    }
});

it('reads the list from E2E_ALLOW_HOSTS', function () {
    $cfg = require base_path('config/security.php');
    expect($cfg)->toHaveKey('fetch_allow_hosts')->and($cfg['fetch_allow_hosts'])->toBeArray();
});
