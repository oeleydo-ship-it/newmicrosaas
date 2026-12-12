<?php

use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;

dataset('unsafe urls', [
    // IP literals in every encoding
    'http://127.0.0.1' => ['http://127.0.0.1', 'ip_literal'],
    'http://127.1' => ['http://127.1', 'ip_literal'],
    'http://2130706433' => ['http://2130706433', 'ip_literal'],
    'http://0x7f.0.0.1' => ['http://0x7f.0.0.1', 'ip_literal'],
    'http://0177.0.0.1' => ['http://0177.0.0.1', 'ip_literal'],
    'http://0x7f000001' => ['http://0x7f000001', 'ip_literal'],
    'http://017700000001' => ['http://017700000001', 'ip_literal'],
    'http://127.0.1 (3 parts)' => ['http://127.0.1', 'ip_literal'],
    'http://[::1]' => ['http://[::1]', 'ip_literal'],
    'http://[::1]:80/' => ['http://[::1]:80/', 'ip_literal'],
    'http://[::ffff:127.0.0.1]' => ['http://[::ffff:127.0.0.1]', 'ip_literal'],
    'http://[2606:4700:4700::1111]/ public v6' => ['http://[2606:4700:4700::1111]/', 'ip_literal'],
    'http://169.254.169.254/latest/meta-data' => ['http://169.254.169.254/latest/meta-data', 'ip_literal'],
    'http://93.184.216.34/ public v4 literal' => ['http://93.184.216.34/', 'ip_literal'],
    'http://1.2.3.4.5/' => ['http://1.2.3.4.5/', 'ip_literal'],
    'fullwidth digits' => ['http://１２７.0.0.1/', 'ip_literal'],
    'ideographic full stops' => ["http://127\u{3002}0\u{3002}0\u{3002}1/", 'ip_literal'],
    // userinfo
    'http://user@host' => ['http://user@host', 'userinfo'],
    'http://user:pw@example.com/' => ['http://user:pw@example.com/', 'userinfo'],
    'http://example.com@127.0.0.1/' => ['http://example.com@127.0.0.1/', 'userinfo'],
    'http://@example.com/' => ['http://@example.com/', 'userinfo'],
    // schemes
    'file:///etc/passwd' => ['file:///etc/passwd', 'bad_scheme'],
    'gopher://' => ['gopher://', 'bad_scheme'],
    'gopher://example.com:70/_x' => ['gopher://example.com:70/_x', 'bad_scheme'],
    'ftp://example.com/' => ['ftp://example.com/', 'bad_scheme'],
    'javascript:alert(1)' => ['javascript:alert(1)', 'bad_scheme'],
    'data:text/html,hi' => ['data:text/html,hi', 'bad_scheme'],
    'dict://example.com:11211/' => ['dict://example.com:11211/', 'bad_scheme'],
    'no scheme' => ['example.com/path', 'bad_scheme'],
    'scheme-relative' => ['//example.com/', 'bad_scheme'],
    'http:example.com' => ['http:example.com', 'bad_scheme'],
    'empty string' => ['', 'bad_scheme'],
    // hosts
    'http://localhost' => ['http://localhost', 'blocked_host'],
    'http://LOCALHOST/' => ['http://LOCALHOST/', 'blocked_host'],
    'http://localhost./' => ['http://localhost./', 'invalid_host'],
    'http://foo.localhost' => ['http://foo.localhost', 'blocked_host'],
    'http://printer.local' => ['http://printer.local', 'blocked_host'],
    'http://db.internal' => ['http://db.internal', 'blocked_host'],
    'http://x.intranet' => ['http://x.intranet', 'blocked_host'],
    'http://router.lan' => ['http://router.lan', 'blocked_host'],
    'http://host.localdomain' => ['http://host.localdomain', 'blocked_host'],
    'http://intranet single label' => ['http://intranet', 'blocked_host'],
    'http://metadata single label' => ['http://metadata/', 'blocked_host'],
    'http://example.com. trailing dot' => ['http://example.com./', 'invalid_host'],
    'http://a..b.com empty label' => ['http://a..b.com/', 'invalid_host'],
    'http://.example.com leading dot' => ['http://.example.com/', 'invalid_host'],
    'http://-bad.example.com' => ['http://-bad.example.com/', 'invalid_host'],
    'http://bad-.example.com' => ['http://bad-.example.com/', 'invalid_host'],
    'http://exa_mple.com underscore' => ['http://exa_mple.com/', 'invalid_host'],
    'http://ex%61mple.com percent-encoded host' => ['http://ex%61mple.com/', 'invalid_host'],
    'http://xn--.example.com bad punycode' => ['http://xn--.example.com/', 'invalid_host'],
    'empty host' => ['http:///path', 'invalid_host'],
    'http://' => ['http://', 'invalid_host'],
    'http://:80/' => ['http://:80/', 'invalid_host'],
    'label > 63 chars' => ['http://'.str_repeat('a', 64).'.com/', 'invalid_host'],
    'host > 253 chars' => ['http://'.implode('.', array_fill(0, 60, 'abcd')).'.com/', 'invalid_host'],
    // ports
    'http://example.com:8080/' => ['http://example.com:8080/', 'bad_port'],
    'http://example.com:22/' => ['http://example.com:22/', 'bad_port'],
    'https://example.com:8443/' => ['https://example.com:8443/', 'bad_port'],
    'http://example.com:0/' => ['http://example.com:0/', 'bad_port'],
    'http://example.com:99999/' => ['http://example.com:99999/', 'bad_port'],
    'http://example.com:/ empty port' => ['http://example.com:/', 'invalid_host'],
    'http://example.com:80x/' => ['http://example.com:80x/', 'bad_port'],
    // characters
    'space in host' => ['http://exa mple.com/', 'bad_characters'],
    'trailing space' => ['http://example.com/ ', 'bad_characters'],
    'leading space' => [' http://example.com/', 'bad_characters'],
    'tab' => ["http://example.com/a\tb", 'bad_characters'],
    'CRLF' => ["http://example.com/\r\nHost: evil", 'bad_characters'],
    'NUL' => ["http://example.com/\0", 'bad_characters'],
    'backslash in path' => ['http://example.com/a\\b', 'bad_characters'],
    'backslash authority confusion' => ['http://example.com\\@evil.com/', 'bad_characters'],
    'DEL' => ["http://example.com/\x7f", 'bad_characters'],
    // length
    'url over 2048 chars' => ['http://example.com/'.str_repeat('a', 2030), 'url_too_long'],
]);

it('rejects unsafe URLs with a machine-readable reason', function (string $url, string $reason) {
    try {
        (new UrlNormalizer)->normalize($url);
    } catch (UnsafeUrlException $e) {
        expect($e->reason)->toBe($reason);

        return;
    }
    $this->fail("Expected UnsafeUrlException for {$url}");
})->with('unsafe urls');

dataset('canonical urls', [
    'lowercases host, strips fragment' => ['https://Example.COM/Path#frag', 'https://example.com/Path', 'example.com'],
    'adds root path' => ['http://example.com', 'http://example.com/', 'example.com'],
    'query only' => ['http://example.com?a=1', 'http://example.com/?a=1', 'example.com'],
    'drops default http port' => ['http://example.com:80/x', 'http://example.com/x', 'example.com'],
    'drops default https port' => ['https://example.com:443/x', 'https://example.com/x', 'example.com'],
    'keeps cross-scheme port' => ['http://example.com:443/x', 'http://example.com:443/x', 'example.com'],
    'uppercase scheme' => ['HTTPS://example.com/', 'https://example.com/', 'example.com'],
    'strips utm_*' => ['https://example.com/?utm_source=a&UTM_Campaign=b&x=1', 'https://example.com/?x=1', 'example.com'],
    'strips every tracker' => [
        'https://example.com/p?fbclid=1&gclid=2&msclkid=3&mc_cid=4&mc_eid=5&ref=6&ref_src=7&igshid=8&keep=1',
        'https://example.com/p?keep=1', 'example.com',
    ],
    'does not strip look-alikes' => ['https://example.com/?reference=1&utmx=2', 'https://example.com/?reference=1&utmx=2', 'example.com'],
    'sorts remaining params' => ['https://example.com/?b=2&a=1&c=3', 'https://example.com/?a=1&b=2&c=3', 'example.com'],
    'all params stripped drops ?' => ['https://example.com/a?utm_source=x&ref=y', 'https://example.com/a', 'example.com'],
    'idn to punycode' => ['https://bücher.example/', 'https://xn--bcher-kva.example/', 'xn--bcher-kva.example'],
    'idn uppercase' => ['https://BÜCHER.example/x', 'https://xn--bcher-kva.example/x', 'xn--bcher-kva.example'],
    'url with @ in fragment is not userinfo' => ['http://example.com/#@127.0.0.1', 'http://example.com/', 'example.com'],
    'registrable domain of subdomain' => ['https://www.blog.example.com/', 'https://www.blog.example.com/', 'example.com'],
    'multi-label suffix co.uk' => ['https://www.foo.example.co.uk/x', 'https://www.foo.example.co.uk/x', 'example.co.uk'],
    'multi-label suffix com.au' => ['https://shop.example.com.au/', 'https://shop.example.com.au/', 'example.com.au'],
    'platform suffix vercel.app' => ['https://app.my.vercel.app/', 'https://app.my.vercel.app/', 'my.vercel.app'],
    'platform suffix github.io' => ['https://user.github.io/repo', 'https://user.github.io/repo', 'user.github.io'],
]);

it('produces a stable canonical form and registrable domain', function (string $input, string $canonical, string $domain) {
    $n = (new UrlNormalizer)->normalize($input);
    expect($n->canonical)->toBe($canonical)
        ->and($n->domain)->toBe($domain)
        ->and($n->scheme)->toBe(parse_url($canonical, PHP_URL_SCHEME))
        ->and($n->host)->toBe(parse_url($canonical, PHP_URL_HOST));
})->with('canonical urls');

it('is idempotent', function () {
    $n = new UrlNormalizer;
    $once = $n->normalize('https://Example.com:443/a?b=2&utm_x=1&a=1#f')->canonical;
    expect($n->normalize($once)->canonical)->toBe($once);
});

it('honours a configurable port allow-list', function () {
    $n = new UrlNormalizer(allowedPorts: [80, 443, 8443]);
    expect($n->normalize('https://example.com:8443/x')->canonical)->toBe('https://example.com:8443/x');
    expect(fn () => $n->normalize('https://example.com:8080/x'))->toThrow(UnsafeUrlException::class);
});

it('accepts URLs of exactly 2048 characters', function () {
    $base = 'http://example.com/';
    $url = $base.str_repeat('a', 2048 - strlen($base));
    expect(strlen($url))->toBe(2048);
    expect((new UrlNormalizer)->normalize($url)->host)->toBe('example.com');
});
