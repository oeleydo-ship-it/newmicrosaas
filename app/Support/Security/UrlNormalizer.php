<?php

namespace App\Support\Security;

/**
 * Strict, self-contained URL parser/normalizer for user-supplied URLs.
 *
 * It does NOT rely on parse_url() for validation (parsers disagree about backslashes, userinfo and odd authorities,
 * which is the root of most SSRF bypasses). It accepts a small, well-defined grammar and rejects everything else:
 *
 *   http(s)://host[:port][/path][?query][#fragment]
 *
 * Policy decisions:
 *  - Only http/https; no userinfo; ports limited to an allow-list (default 80, 443).
 *  - ALL IP-literal hosts are rejected, public ones included (reason ip_literal). A submission is a website, which
 *    has a domain name; refusing literals removes every decimal/hex/octal/short/bracketed/mapped encoding trick in one
 *    rule. Detection: a bracketed or colon-containing host, or a host whose last label is all digits or 0x-hex
 *    (every legacy inet_aton form ends in such a label, and no real TLD is numeric). IDN hosts are converted to
 *    punycode first (UTS46, non-transitional, STD3, bidi and joiner checks) and then re-validated, so fullwidth digits
 *    and ideographic dots cannot smuggle a literal through.
 *  - Reserved/internal names are rejected: localhost, *.localhost, *.local, *.internal, *.intranet, *.lan, *.localdomain,
 *    *.home, *.corp, *.home.arpa, *.arpa, *.onion and any single-label host. Trailing dots are rejected.
 *  - Whitespace, control characters, DEL, backslashes and URLs over 2048 bytes are rejected.
 *
 * Canonical form: lowercase host, default port dropped, fragment removed, tracking parameters removed
 * (utm_*, fbclid, gclid, msclkid, mc_cid, mc_eid, ref, ref_src, igshid), remaining query pairs sorted, path at least "/".
 *
 * `domain` is the registrable-ish domain computed from an embedded list of common multi-label public suffixes
 * (co.uk, com.au, ...) and popular hosting platforms where each customer owns a subdomain (github.io, vercel.app, ...).
 * It is NOT the full Public Suffix List: unlisted multi-label suffixes (e.g. rarely used ccTLD second levels) fall back
 * to "last two labels". Do not use `domain` for security decisions across tenants; use it for grouping and display.
 */
final class UrlNormalizer
{
    public const MAX_LENGTH = 2048;

    private const BLOCKED_SUFFIXES = [
        'localhost', 'local', 'internal', 'intranet', 'lan', 'localdomain', 'home', 'corp', 'home.arpa', 'arpa', 'onion',
    ];

    private const TRACKING_PARAMS = ['fbclid', 'gclid', 'msclkid', 'mc_cid', 'mc_eid', 'ref', 'ref_src', 'igshid'];

    /** Multi-label suffixes under which every registrant owns a second-level name (ccTLD structures). */
    private const MULTI_LABEL_SUFFIXES = [
        'co.uk', 'org.uk', 'me.uk', 'ac.uk', 'gov.uk', 'ltd.uk', 'plc.uk', 'net.uk', 'sch.uk',
        'com.au', 'net.au', 'org.au', 'edu.au', 'gov.au', 'id.au',
        'co.nz', 'org.nz', 'net.nz', 'govt.nz', 'ac.nz',
        'co.jp', 'ne.jp', 'or.jp', 'ac.jp', 'go.jp',
        'co.in', 'net.in', 'org.in', 'firm.in', 'gen.in', 'ind.in', 'ac.in',
        'co.za', 'org.za', 'net.za', 'com.br', 'net.br', 'org.br', 'com.mx', 'org.mx', 'com.ar', 'com.co', 'com.pe', 'com.ve',
        'com.cn', 'net.cn', 'org.cn', 'com.hk', 'com.sg', 'com.tw', 'com.tr', 'com.ua', 'com.my', 'com.ph', 'com.pk', 'com.ng',
        'com.eg', 'com.sa', 'com.vn', 'co.il', 'co.kr', 'or.kr', 'co.id', 'co.th', 'co.ke', 'co.ug', 'co.tz',
    ];

    /** Hosting platforms where the label left of the suffix identifies one customer. */
    private const PLATFORM_SUFFIXES = [
        'github.io', 'gitlab.io', 'vercel.app', 'netlify.app', 'pages.dev', 'workers.dev', 'herokuapp.com', 'web.app',
        'firebaseapp.com', 'onrender.com', 'fly.dev', 'azurewebsites.net', 'cloudfront.net', 'amazonaws.com',
        'blogspot.com', 'wordpress.com', 'webflow.io', 'wixsite.com', 'notion.site', 'replit.app', 'repl.co', 'glitch.me',
        'streamlit.app', 'hf.space', 'railway.app', 'surge.sh', 'framer.website', 'carrd.co', 'bubbleapps.io', 'vercel.dev',
    ];

    /** @param list<int> $allowedPorts */
    public function __construct(private readonly array $allowedPorts = [80, 443]) {}

    /**
     * @throws UnsafeUrlException
     */
    public function normalize(string $url): NormalizedUrl
    {
        if (strlen($url) > self::MAX_LENGTH) {
            throw new UnsafeUrlException('URL is too long.', 'url_too_long');
        }
        // Control chars, space, DEL and backslash anywhere. (Non-ASCII bytes are allowed: IDN hosts, UTF-8 paths.)
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new UnsafeUrlException('URL contains whitespace, control characters or backslashes.', 'bad_characters');
        }
        if (! preg_match('#^([A-Za-z][A-Za-z0-9+.\-]*)://(.*)$#s', $url, $m)) {
            throw new UnsafeUrlException('Only absolute http(s) URLs are accepted.', 'bad_scheme');
        }
        $scheme = strtolower($m[1]);
        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new UnsafeUrlException('Only http and https URLs are accepted.', 'bad_scheme');
        }

        // authority = up to the first / ? #
        $rest = $m[2];
        $authEnd = strcspn($rest, '/?#');
        $authority = substr($rest, 0, $authEnd);
        $tail = substr($rest, $authEnd);

        if (str_contains($authority, '@')) {
            throw new UnsafeUrlException('Credentials in URLs are not accepted.', 'userinfo', $this->safeHostLabel($authority));
        }

        [$hostRaw, $port] = $this->splitHostPort($authority, $scheme);
        $host = $this->normalizeHost($hostRaw);

        if (! in_array($port, $this->allowedPorts, true)) {
            throw new UnsafeUrlException('Port not allowed.', 'bad_port', $host);
        }

        [$path, $query] = $this->splitPathQuery($tail);
        $defaultPort = $scheme === 'https' ? 443 : 80;
        $canonical = $scheme.'://'.$host.($port === $defaultPort ? '' : ':'.$port).$path.($query === '' ? '' : '?'.$query);

        return new NormalizedUrl($scheme, $host, $canonical, $this->registrableDomain($host), $port);
    }

    /** @return array{0: string, 1: int} */
    private function splitHostPort(string $authority, string $scheme): array
    {
        if ($authority === '') {
            throw new UnsafeUrlException('Missing host.', 'invalid_host');
        }
        if (str_starts_with($authority, '[') || substr_count($authority, ':') > 1) {
            throw new UnsafeUrlException('IP-literal hosts are not accepted.', 'ip_literal');
        }
        $port = $scheme === 'https' ? 443 : 80;
        $host = $authority;
        if (($colon = strpos($authority, ':')) !== false) {
            $host = substr($authority, 0, $colon);
            $portStr = substr($authority, $colon + 1);
            if ($portStr === '') {
                throw new UnsafeUrlException('Empty port.', 'invalid_host');
            }
            if (! preg_match('/^[0-9]{1,5}$/D', $portStr) || (int) $portStr < 1 || (int) $portStr > 65535) {
                throw new UnsafeUrlException('Port not allowed.', 'bad_port');
            }
            $port = (int) $portStr;
        }
        if ($host === '') {
            throw new UnsafeUrlException('Missing host.', 'invalid_host');
        }

        return [$host, $port];
    }

    private function normalizeHost(string $host): string
    {
        if (str_contains($host, '%')) {
            throw new UnsafeUrlException('Percent-encoding in host.', 'invalid_host');
        }
        if (preg_match('/[^\x00-\x7f]/', $host)) {
            $ascii = idn_to_ascii(
                $host,
                IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ | IDNA_USE_STD3_RULES,
                INTL_IDNA_VARIANT_UTS46,
            );
            if ($ascii === false || $ascii === '') {
                throw new UnsafeUrlException('Invalid internationalized host.', 'invalid_host');
            }
            $host = $ascii;
        }
        $host = strtolower($host);

        // Re-validate the (possibly converted) ASCII host.
        if (str_contains($host, ':') || str_starts_with($host, '[')) {
            throw new UnsafeUrlException('IP-literal hosts are not accepted.', 'ip_literal');
        }
        if (str_ends_with($host, '.')) {
            throw new UnsafeUrlException('Trailing dot in host.', 'invalid_host');
        }
        if (strlen($host) > 253) {
            throw new UnsafeUrlException('Host too long.', 'invalid_host');
        }
        $labels = explode('.', $host);
        foreach ($labels as $label) {
            if (! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $label)) {
                throw new UnsafeUrlException('Invalid host label.', 'invalid_host', $this->safeHostLabel($host));
            }
            if (str_starts_with($label, 'xn--') && ! $this->validPunycode($label)) {
                throw new UnsafeUrlException('Invalid punycode label.', 'invalid_host', $this->safeHostLabel($host));
            }
        }
        // Any legacy inet_aton spelling (127.1, 2130706433, 0x7f.0.0.1, 0177.0.0.1) ends in a numeric label.
        $last = end($labels);
        if (preg_match('/^(?:[0-9]+|0x[0-9a-f]*)$/D', $last)) {
            throw new UnsafeUrlException('IP-literal hosts are not accepted.', 'ip_literal');
        }
        if (count($labels) < 2) {
            throw new UnsafeUrlException('Single-label hosts are not accepted.', 'blocked_host', $host);
        }
        foreach (self::BLOCKED_SUFFIXES as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                throw new UnsafeUrlException('Internal host names are not accepted.', 'blocked_host', $host);
            }
        }

        return $host;
    }

    private function validPunycode(string $label): bool
    {
        // Must decode to something non-empty that re-encodes to the same label.
        $decoded = idn_to_utf8($label, IDNA_NONTRANSITIONAL_TO_UNICODE | IDNA_USE_STD3_RULES, INTL_IDNA_VARIANT_UTS46);

        return $decoded !== false && $decoded !== '' && $decoded !== $label;
    }

    /** @return array{0: string, 1: string} path (>= "/"), canonical query */
    private function splitPathQuery(string $tail): array
    {
        if (($hash = strpos($tail, '#')) !== false) {
            $tail = substr($tail, 0, $hash);
        }
        $query = '';
        if (($q = strpos($tail, '?')) !== false) {
            $query = substr($tail, $q + 1);
            $tail = substr($tail, 0, $q);
        }
        $path = $tail === '' ? '/' : $tail;

        $pairs = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $key = strtolower(urldecode(explode('=', $pair, 2)[0]));
            if (str_starts_with($key, 'utm_') || in_array($key, self::TRACKING_PARAMS, true)) {
                continue;
            }
            $pairs[] = $pair;
        }
        sort($pairs, SORT_STRING);

        return [$path, implode('&', $pairs)];
    }

    private function registrableDomain(string $host): string
    {
        $labels = explode('.', $host);
        $n = count($labels);
        if ($n <= 2) {
            return $host;
        }
        $last2 = implode('.', array_slice($labels, -2));
        if (in_array($last2, self::PLATFORM_SUFFIXES, true) || in_array($last2, self::MULTI_LABEL_SUFFIXES, true)) {
            return implode('.', array_slice($labels, -3));
        }

        return $last2;
    }

    /** Host-like text for logging only: printable, bounded, no userinfo. */
    private function safeHostLabel(string $s): ?string
    {
        $s = substr($s, (int) strrpos($s, '@') + (str_contains($s, '@') ? 1 : 0));
        $s = strtolower(substr($s, 0, 255));

        return preg_match('/^[a-z0-9.\-]+$/D', $s) ? $s : null;
    }
}
