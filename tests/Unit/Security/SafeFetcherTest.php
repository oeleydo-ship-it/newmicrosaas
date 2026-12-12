<?php

use App\Support\Security\FetchedPage;
use App\Support\Security\FetchFailedException;
use App\Support\Security\IpGuard;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Tests\Support\Ssrf\ArrayLogger;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

const SSRF_MB2 = 2 * 1024 * 1024;

function fxHtml(string $body = '<html>ok</html>', array $headers = []): array
{
    return ['status' => 200, 'headers' => ['Content-Type' => 'text/html; charset=utf-8'] + $headers, 'chunks' => [$body]];
}

function fxRedirect(string $to, int $status = 302, array $headers = []): array
{
    return ['status' => $status, 'headers' => ['Location' => $to] + $headers];
}

function fxFetcher(FakeDnsResolver $dns, FakeTransport $transport, array $opts = []): SafeFetcher
{
    return new SafeFetcher(
        dns: $dns,
        transport: $transport,
        normalizer: new UrlNormalizer,
        ipGuard: new IpGuard,
        logger: $opts['logger'] ?? new ArrayLogger,
        allowedContentTypes: $opts['allowedContentTypes'] ?? null,
        clock: $opts['clock'] ?? null,
    );
}

function fxDns(array $extra = []): FakeDnsResolver
{
    return new FakeDnsResolver($extra + [
        'example.com' => ['93.184.216.34'],
        'www.example.com' => ['93.184.216.35'],
        'other.example.org' => ['203.0.114.7'],
        'evil.example' => ['198.20.0.9'],
        'internal-alias.example.com' => ['10.0.0.5'],
    ]);
}

dataset('unsafe fetch urls', [
    'http://127.0.0.1' => ['http://127.0.0.1'],
    'http://127.1' => ['http://127.1'],
    'http://2130706433' => ['http://2130706433'],
    'http://0x7f.0.0.1' => ['http://0x7f.0.0.1'],
    'http://[::1]' => ['http://[::1]'],
    'http://[::ffff:127.0.0.1]' => ['http://[::ffff:127.0.0.1]'],
    'http://169.254.169.254/latest/meta-data' => ['http://169.254.169.254/latest/meta-data'],
    'http://user@host' => ['http://user@host'],
    'file:///etc/passwd' => ['file:///etc/passwd'],
    'gopher://' => ['gopher://'],
    'http://localhost' => ['http://localhost'],
]);

it('refuses unsafe URLs before any DNS lookup or connection', function (string $url) {
    $dns = fxDns();
    $transport = new FakeTransport([fxHtml()]);

    expect(fn () => fxFetcher($dns, $transport)->get($url))->toThrow(UnsafeUrlException::class);
    expect($transport->requests)->toBeEmpty()->and($dns->totalCalls())->toBe(0);
})->with('unsafe fetch urls');

it('refuses a hostname that resolves to a private address', function () {
    $transport = new FakeTransport([fxHtml()]);
    try {
        fxFetcher(fxDns(), $transport)->get('http://internal-alias.example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('private_ip');
    }
    expect($transport->requests)->toBeEmpty();
});

it('refuses when any A/AAAA record is private (mixed answers)', function () {
    $dns = fxDns(['mixed.example.com' => ['93.184.216.34', '10.0.0.5']]);
    $transport = new FakeTransport([fxHtml()]);
    expect(fn () => fxFetcher($dns, $transport)->get('https://mixed.example.com/'))
        ->toThrow(UnsafeUrlException::class);
    expect($transport->requests)->toBeEmpty();
});

it('refuses when the private record comes first or the answer mixes v4 and v6', function () {
    $dns = fxDns([
        'a.example.com' => ['10.0.0.5', '93.184.216.34'],
        'b.example.com' => ['93.184.216.34', 'fd00::1'],
        'c.example.com' => ['93.184.216.34', '::ffff:127.0.0.1'],
    ]);
    foreach (['a', 'b', 'c'] as $h) {
        $transport = new FakeTransport([fxHtml()]);
        expect(fn () => fxFetcher($dns, $transport)->get("https://{$h}.example.com/"))
            ->toThrow(UnsafeUrlException::class);
        expect($transport->requests)->toBeEmpty();
    }
});

it('refuses an AAAA-only private answer', function () {
    $dns = fxDns(['v6.example.com' => ['fd12:3456::1']]);
    $transport = new FakeTransport([fxHtml()]);
    expect(fn () => fxFetcher($dns, $transport)->get('https://v6.example.com/'))->toThrow(UnsafeUrlException::class);
    expect($transport->requests)->toBeEmpty();
});

it('accepts a public AAAA record and pins to it', function () {
    $dns = fxDns(['v6.example.com' => ['2606:4700:4700::1111']]);
    $transport = new FakeTransport([fxHtml()]);
    fxFetcher($dns, $transport)->get('https://v6.example.com/');
    expect($transport->requests[0]->pinnedIp)->toBe('2606:4700:4700::1111');
});

it('treats an empty DNS answer as a fetch failure, not a policy violation', function () {
    $transport = new FakeTransport([fxHtml()]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://nxdomain.example.com/');
        $this->fail('expected exception');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('dns_failed');
    }
});

it('fetches a page, pinned to the validated IP with the original host and a clear user agent', function () {
    config(['app.name' => 'AI Directory', 'app.url' => 'https://aidir.test']);
    $dns = fxDns();
    $transport = new FakeTransport([fxHtml('<html>hello</html>')]);

    $page = fxFetcher($dns, $transport)->get('https://Example.com/a?utm_source=x&b=1');

    expect($page)->toBeInstanceOf(FetchedPage::class)
        ->and($page->finalUrl)->toBe('https://example.com/a?b=1')
        ->and($page->status)->toBe(200)
        ->and($page->contentType)->toBe('text/html')
        ->and($page->body)->toBe('<html>hello</html>')
        ->and($page->redirects)->toBe([]);

    $req = $transport->requests[0];
    expect($req->pinnedIp)->toBe('93.184.216.34')
        ->and($req->host)->toBe('example.com')
        ->and($req->port)->toBe(443)
        ->and($req->url)->toBe('https://example.com/a?b=1')   // hostname kept: Host header and SNI are the hostname
        ->and($req->headers['User-Agent'])->toBe('AI DirectoryBot/1.0 (+https://aidir.test)')
        ->and($req->timeoutMs)->toBeLessThanOrEqual(10_000)
        ->and($req->connectTimeoutMs)->toBeLessThanOrEqual(5_000);
});

it('never sends cookies or authorization, and does not replay Set-Cookie on later hops', function () {
    $transport = new FakeTransport([
        fxRedirect('https://www.example.com/', 302, ['Set-Cookie' => 'sid=abc; Path=/']),
        fxHtml(),
    ]);
    fxFetcher(fxDns(), $transport)->get('https://example.com/');

    expect($transport->requests)->toHaveCount(2);
    foreach ($transport->requests as $req) {
        $names = array_map('strtolower', array_keys($req->headers));
        expect($names)->not->toContain('cookie')->not->toContain('authorization')->not->toContain('host');
    }
});

it('is pinned to the FIRST validated IP and never re-resolves (DNS rebinding)', function () {
    // First lookup: public. Any later lookup would answer with a private address.
    $dns = new FakeDnsResolver(['rebind.example.com' => [['93.184.216.34'], ['127.0.0.1']]]);
    $transport = new FakeTransport([fxHtml()]);

    $page = fxFetcher($dns, $transport)->get('https://rebind.example.com/');

    expect($page->status)->toBe(200)
        ->and($dns->calls['rebind.example.com'])->toBe(1)
        ->and($transport->requests)->toHaveCount(1)
        ->and($transport->requests[0]->pinnedIp)->toBe('93.184.216.34');
});

it('pins to the first validated address when several public records exist', function () {
    $dns = fxDns(['multi.example.com' => ['93.184.216.40', '93.184.216.41']]);
    $transport = new FakeTransport([fxHtml()]);
    fxFetcher($dns, $transport)->get('https://multi.example.com/');
    expect($transport->requests[0]->pinnedIp)->toBe('93.184.216.40');
});

it('aborts if the transport reports a different peer than the pinned IP', function () {
    $transport = new FakeTransport([fxHtml() + ['primaryIp' => '10.0.0.5']]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('pin_mismatch');
    }
});

// ---- redirects -------------------------------------------------------------------------------------------------

it('refuses a redirect to a private IP literal', function (string $location) {
    $transport = new FakeTransport([fxRedirect($location), fxHtml()]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('redirect_to_private');
    }
    expect($transport->requests)->toHaveCount(1);
})->with([
    'loopback' => 'http://127.0.0.1/admin',
    'metadata' => 'http://169.254.169.254/latest/meta-data',
    'decimal' => 'http://2130706433/',
    'v6 loopback' => 'http://[::1]/',
    'localhost' => 'http://localhost/',
]);

it('refuses a redirect to a hostname that resolves to a private IP', function () {
    $transport = new FakeTransport([fxRedirect('https://internal-alias.example.com/'), fxHtml()]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('redirect_to_private');
    }
    expect($transport->requests)->toHaveCount(1);
});

it('refuses non-http redirect targets', function () {
    $transport = new FakeTransport([fxRedirect('file:///etc/passwd'), fxHtml()]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('bad_scheme');
    }
});

it('refuses an https to http downgrade but allows http to https', function () {
    $transport = new FakeTransport([fxRedirect('http://www.example.com/'), fxHtml()]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('https_downgrade');
    }
    expect($transport->requests)->toHaveCount(1);

    $transport = new FakeTransport([fxRedirect('https://www.example.com/x'), fxHtml()]);
    $page = fxFetcher(fxDns(), $transport)->get('http://example.com/');
    expect($page->finalUrl)->toBe('https://www.example.com/x')->and($page->redirects)->toBe(['http://example.com/']);
});

it('lets a protocol-relative redirect inherit the current scheme', function () {
    $transport = new FakeTransport([fxRedirect('//www.example.com/'), fxHtml()]);
    $page = fxFetcher(fxDns(), $transport)->get('https://example.com/');
    expect($page->finalUrl)->toBe('https://www.example.com/');
});

it('resolves relative redirects against the current URL', function (string $start, string $location, string $expected) {
    $transport = new FakeTransport([fxRedirect($location), fxHtml()]);
    $page = fxFetcher(fxDns(), $transport)->get($start);
    expect($page->finalUrl)->toBe($expected);
    expect($transport->requests[1]->pinnedIp)->toBe('93.184.216.34');
})->with([
    'absolute path' => ['https://example.com/a/b?x=1', '/c/d', 'https://example.com/c/d'],
    'relative path' => ['https://example.com/a/b', 'c', 'https://example.com/a/c'],
    'dot segments' => ['https://example.com/a/b/c', '../../d', 'https://example.com/d'],
    'query only' => ['https://example.com/a/b', '?q=1', 'https://example.com/a/b?q=1'],
    'fragment only' => ['https://example.com/a', '#x', 'https://example.com/a'],
    'above root' => ['https://example.com/a', '../../../z', 'https://example.com/z'],
]);

it('re-resolves and re-pins on a protocol-relative redirect to another host', function () {
    $dns = fxDns();
    $transport = new FakeTransport([fxRedirect('//evil.example/landing'), fxHtml()]);

    $page = fxFetcher($dns, $transport)->get('https://example.com/');

    expect($page->finalUrl)->toBe('https://evil.example/landing')
        ->and($dns->calls['evil.example'])->toBe(1)
        ->and($transport->requests[1]->pinnedIp)->toBe('198.20.0.9')
        ->and($transport->requests[1]->host)->toBe('evil.example');
});

it('refuses a protocol-relative redirect to a private host', function () {
    $dns = fxDns(['sneaky.example' => ['192.168.1.10']]);
    $transport = new FakeTransport([fxRedirect('//sneaky.example/'), fxHtml()]);
    expect(fn () => fxFetcher($dns, $transport)->get('https://example.com/'))->toThrow(UnsafeUrlException::class);
    expect($transport->requests)->toHaveCount(1);
});

it('follows at most 5 redirects', function () {
    // 5 redirects then a page: fine.
    $script = array_fill(0, 5, fxRedirect('/next'));
    $script[] = fxHtml();
    $page = fxFetcher(fxDns(), new FakeTransport($script))->get('https://example.com/');
    expect($page->redirects)->toHaveCount(5);

    // 6 redirects: refused, and the 6th redirect is never followed.
    $transport = new FakeTransport(array_fill(0, 7, fxRedirect('/next')));
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('too_many_redirects');
    }
    expect($transport->requests)->toHaveCount(6);
});

it('treats a 3xx without Location as a failure', function () {
    $transport = new FakeTransport([['status' => 302, 'headers' => []]]);
    expect(fn () => fxFetcher(fxDns(), $transport)->get('https://example.com/'))->toThrow(FetchFailedException::class);
});

it('rejects a Location header with control characters or backslashes', function (string $loc) {
    $transport = new FakeTransport([fxRedirect($loc), fxHtml()]);
    expect(fn () => fxFetcher(fxDns(), $transport)->get('https://example.com/'))->toThrow(UnsafeUrlException::class);
})->with(["/a\r\nSet-Cookie: x", '/a\\b', "/a\0b", '\\\\evil.example/']);

it('does not follow Refresh headers or meta refresh', function () {
    $transport = new FakeTransport([
        fxHtml('<meta http-equiv="refresh" content="0;url=http://127.0.0.1/">', ['Refresh' => '0; url=http://127.0.0.1/']),
    ]);
    $dns = fxDns();
    $page = fxFetcher($dns, $transport)->get('https://example.com/');
    expect($transport->requests)->toHaveCount(1)->and($page->redirects)->toBe([]);
    expect($dns->totalCalls())->toBe(1);
});

it('re-normalizes redirect targets (userinfo and odd ports are refused)', function (string $loc) {
    $transport = new FakeTransport([fxRedirect($loc), fxHtml()]);
    expect(fn () => fxFetcher(fxDns(), $transport)->get('https://example.com/'))->toThrow(UnsafeUrlException::class);
})->with(['https://user:pw@www.example.com/', 'https://www.example.com:8443/', 'https://www.example.com:22/']);

// ---- body / content-type ---------------------------------------------------------------------------------------

it('aborts once the body exceeds 2 MB, without reading the remainder', function () {
    $chunk = str_repeat('a', 512 * 1024);
    $transport = new FakeTransport([['status' => 200, 'headers' => ['Content-Type' => 'text/html'], 'chunks' => array_fill(0, 20, $chunk)]]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('body_too_large');
    }
    expect($transport->delivered[0])->toBeLessThanOrEqual(5);
});

it('accepts a body of exactly 2 MB', function () {
    $transport = new FakeTransport([['status' => 200, 'headers' => ['Content-Type' => 'text/html'], 'chunks' => [str_repeat('a', SSRF_MB2)]]]);
    $page = fxFetcher(fxDns(), $transport)->get('https://example.com/');
    expect(strlen($page->body))->toBe(SSRF_MB2);
});

it('aborts when Content-Length lies (declares 100 bytes, sends more than 2 MB)', function () {
    $chunk = str_repeat('a', 256 * 1024);
    $transport = new FakeTransport([['status' => 200, 'headers' => ['Content-Type' => 'text/html', 'Content-Length' => '100'], 'chunks' => array_fill(0, 40, $chunk)]]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('body_too_large');
    }
    expect($transport->delivered[0])->toBeLessThan(40);
});

it('aborts before reading anything when Content-Length declares too much', function () {
    $transport = new FakeTransport([['status' => 200, 'headers' => ['Content-Type' => 'text/html', 'Content-Length' => (string) (SSRF_MB2 + 1)], 'chunks' => ['x']]]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('body_too_large');
    }
    expect($transport->delivered[0])->toBe(0);
});

it('rejects disallowed or missing content types without reading the body', function (?string $ct) {
    $headers = $ct === null ? [] : ['Content-Type' => $ct];
    $transport = new FakeTransport([['status' => 200, 'headers' => $headers, 'chunks' => ['PNGDATA']]]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('bad_content_type');
    }
    expect($transport->delivered[0])->toBe(0);
})->with(['image/png', 'application/json', 'text/plain', 'application/octet-stream', 'text/htmlx', 'xtext/html', 'text/html-evil', '', null]);

it('accepts text/html and application/xhtml+xml in any case with parameters', function (string $ct, string $expected) {
    $transport = new FakeTransport([['status' => 200, 'headers' => ['Content-Type' => $ct], 'chunks' => ['<p>x</p>']]]);
    $page = fxFetcher(fxDns(), $transport)->get('https://example.com/');
    expect($page->contentType)->toBe($expected);
})->with([
    ['text/html', 'text/html'],
    ['TEXT/HTML; charset=UTF-8', 'text/html'],
    ['text/html;charset=utf-8', 'text/html'],
    ['  text/html ; charset=utf-8', 'text/html'],
    ['application/xhtml+xml', 'application/xhtml+xml'],
    ['Application/XHTML+XML; charset=utf-8', 'application/xhtml+xml'],
]);

it('lets the caller opt into other content types explicitly', function () {
    $transport = new FakeTransport([['status' => 200, 'headers' => ['Content-Type' => 'text/plain'], 'chunks' => ['token']]]);
    $fetcher = fxFetcher(fxDns(), $transport, ['allowedContentTypes' => ['text/plain']]);
    expect($fetcher->get('https://example.com/.well-known/x.txt')->body)->toBe('token');

    // ...and html is then no longer implicitly allowed
    $transport = new FakeTransport([fxHtml()]);
    $fetcher = fxFetcher(fxDns(), $transport, ['allowedContentTypes' => ['text/plain']]);
    expect(fn () => $fetcher->get('https://example.com/'))->toThrow(UnsafeUrlException::class);
});

// ---- failures --------------------------------------------------------------------------------------------------

it('throws FetchFailedException carrying the status for non-2xx final responses', function (int $status) {
    $transport = new FakeTransport([['status' => $status, 'headers' => ['Content-Type' => 'text/html'], 'chunks' => ['nope']]]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (FetchFailedException $e) {
        expect($e->status)->toBe($status)->and($e->reason)->toBe('http_status');
    }
    expect($transport->delivered[0])->toBe(0);
})->with([404, 403, 410, 500, 503]);

it('propagates transport timeouts as FetchFailedException', function () {
    $transport = new FakeTransport([['throw' => new FetchFailedException('timed out', 'timeout')]]);
    try {
        fxFetcher(fxDns(), $transport)->get('https://example.com/');
        $this->fail('expected exception');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('timeout')->and($e->status)->toBeNull();
    }
});

it('caps TOTAL time across hops: the budget shrinks and expiry fails', function () {
    $now = 1000.0;
    $clock = function () use (&$now) {
        return $now += 4.0; // every clock read burns 4s
    };
    $transport = new FakeTransport([fxRedirect('/a'), fxRedirect('/b'), fxRedirect('/c'), fxHtml()]);

    try {
        fxFetcher(fxDns(), $transport, ['clock' => $clock])->get('https://example.com/');
        $this->fail('expected exception');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('timeout');
    }
    expect(count($transport->requests))->toBeLessThan(4);
    foreach ($transport->requests as $r) {
        expect($r->timeoutMs)->toBeLessThanOrEqual(10_000);
    }
});

// ---- logging ---------------------------------------------------------------------------------------------------

it('logs blocked attempts at warning level with reason and host only', function () {
    $logger = new ArrayLogger;
    try {
        fxFetcher(fxDns(), new FakeTransport([fxHtml()]), ['logger' => $logger])
            ->get('https://internal-alias.example.com/secret/path?token=SECRET123');
    } catch (UnsafeUrlException) {
    }

    expect($logger->records)->toHaveCount(1);
    $rec = $logger->records[0];
    expect($rec['level'])->toBe('warning')
        ->and($rec['context'])->toBe(['reason' => 'private_ip', 'host' => 'internal-alias.example.com'])
        ->and(json_encode($rec))->not->toContain('SECRET123')->not->toContain('/secret/path');
});

it('does not log successful fetches as blocked', function () {
    $logger = new ArrayLogger;
    fxFetcher(fxDns(), new FakeTransport([fxHtml()]), ['logger' => $logger])->get('https://example.com/');
    expect($logger->records)->toBe([]);
});

// ---- DNS inside the time budget --------------------------------------------------------------------------------

it('passes each DNS lookup a timeout of at most 2s and at most the remaining budget', function () {
    $now = 1000.0;
    $clock = function () use (&$now) {
        return $now;
    };
    $dns = new FakeDnsResolver(['example.com' => ['93.184.216.34']], function () use (&$now) {
        $now += 0.5;
    });
    $transport = new FakeTransport([fxRedirect('/a'), fxHtml()]);
    fxFetcher($dns, $transport, ['clock' => $clock])->get('https://example.com/');

    expect($dns->timeouts)->toHaveCount(2);
    foreach ($dns->timeouts as $t) {
        expect($t)->toBeLessThanOrEqual(2.0);
    }
});

it('shrinks the DNS timeout to the remaining budget', function () {
    $now = 1000.0;
    $clock = function () use (&$now) {
        return $now;
    };
    // Each lookup burns 8.5s of the 10s budget.
    $dns = new FakeDnsResolver(['example.com' => ['93.184.216.34']], function () use (&$now) {
        $now += 8.5;
    });
    $transport = new FakeTransport([fxRedirect('/a'), fxHtml()]);
    try {
        fxFetcher($dns, $transport, ['clock' => $clock])->get('https://example.com/');
        $this->fail('expected exception');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('timeout');
    }
    expect($dns->timeouts)->toBe([2.0, 1.5]);
});

it('fails with timeout when a slow resolver overruns the total budget (no request is made)', function () {
    $now = 1000.0;
    $clock = function () use (&$now) {
        return $now;
    };
    $dns = new FakeDnsResolver(['example.com' => ['93.184.216.34']], function () use (&$now) {
        $now += 11.0; // a resolver that ignores its timeout and sleeps 11s
    });
    $transport = new FakeTransport([fxHtml()]);
    try {
        fxFetcher($dns, $transport, ['clock' => $clock])->get('https://example.com/');
        $this->fail('expected exception');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('timeout');
    }
    expect($transport->requests)->toBeEmpty();
});

it('propagates a resolver timeout as FetchFailedException(timeout)', function () {
    $dns = new FakeDnsResolver([], function () {
        throw new FetchFailedException('DNS lookup timed out.', 'timeout');
    });
    try {
        fxFetcher($dns, new FakeTransport([fxHtml()]))->get('https://example.com/');
        $this->fail('expected exception');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('timeout');
    }
});

it('bounds the whole get() by 10s regardless of hop count (DNS + transfer across 6 hops)', function () {
    $now = 1000.0;
    $clock = function () use (&$now) {
        return $now;
    };
    // Each DNS lookup costs 1.9s: 6 hops would need 11.4s of DNS alone.
    $dns = new FakeDnsResolver(['example.com' => ['93.184.216.34']], function () use (&$now) {
        $now += 1.9;
    });
    $transport = new FakeTransport(array_fill(0, 8, fxRedirect('/next')));
    try {
        fxFetcher($dns, $transport, ['clock' => $clock])->get('https://example.com/');
        $this->fail('expected exception');
    } catch (FetchFailedException $e) {
        expect($e->reason)->toBe('timeout');
    }
    expect(count($transport->requests))->toBeLessThan(6)->and($now - 1000.0)->toBeLessThanOrEqual(10.0 + 1.9);
});

it('leaves fast paths unchanged', function () {
    $dns = fxDns();
    $page = fxFetcher($dns, new FakeTransport([fxRedirect('/x'), fxHtml()]))->get('https://example.com/');
    expect($page->finalUrl)->toBe('https://example.com/x')->and($dns->totalCalls())->toBe(2);
});

// ---- user-facing messages --------------------------------------------------------------------------------------

it('shows one generic message for private_ip, redirect_to_private and dns_failed (no DNS-probe oracle)', function () {
    $messages = [];
    foreach (['http://internal-alias.example.com/', 'https://nxdomain.example.com/'] as $u) {
        try {
            fxFetcher(fxDns(), new FakeTransport([fxHtml()]))->get($u);
        } catch (UnsafeUrlException|FetchFailedException $e) {
            $messages[] = $e->publicMessage();
            expect($e->getMessage())->not->toBe($e->publicMessage()); // internal message stays specific
        }
    }
    expect($messages)->toBe(["We couldn't reach that website.", "We couldn't reach that website."]);

    try {
        fxFetcher(fxDns(), new FakeTransport([fxRedirect('http://127.0.0.1/')]))->get('https://example.com/');
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe('redirect_to_private')->and($e->publicMessage())->toBe("We couldn't reach that website.");
    }
    expect((new FetchFailedException('x', 'timeout'))->publicMessage())->toBe("We couldn't reach that website.");
    expect((new UnsafeUrlException('x', 'bad_scheme'))->publicMessage())->not->toContain('x');
});
