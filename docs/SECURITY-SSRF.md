# SSRF protection (SafeFetcher)

Every outbound request made on behalf of a user-supplied URL (metadata fetch, domain-verification file fetch, ...) MUST go
through `App\Support\Security\SafeFetcher`. `tests/Unit/Security/SsrfArchitectureTest.php`
(`no_direct_http_calls_outside_safe_fetcher`) fails the build if anything under `app/` outside
`app/Support/Security/CurlTransport.php` and an explicit allow-list uses `Http::`, `curl_init`, `new GuzzleHttp\Client`,
`file_get_contents('http...')`, `fopen('http...')` or raw sockets. Fixed-destination clients (Stripe, OpenAI, Meilisearch)
are added to the allow-list in that test, with a comment, when they are introduced.

```php
$page = app(SafeFetcher::class)->get($url);   // FetchedPage{finalUrl,status,contentType,body,redirects[]}
// UnsafeUrlException (->reason, ->host): policy violation. FetchFailedException (->reason, ->status): network/remote failure.
```

## Pipeline (per hop, up to 6 requests = the first plus 5 redirects)

1. `UrlNormalizer::normalize()` - strict grammar, own parser (no `parse_url` differential bugs).
2. DNS: `DnsResolver::resolve($host, $timeout)` resolves **once**, with a timeout of `min(2s, remaining budget)`. An empty
   answer is `FetchFailedException(dns_failed)`; an overrun is `FetchFailedException(timeout)`.
   `SystemDnsResolver` (A+AAAA via `dns_get_record`, fallback `gethostbynamel`) cannot be interrupted in-process (no timeout
   parameter; `pcntl_alarm` is unavailable under FPM and unreliable against libc resolvers; `putenv('RES_OPTIONS')` is not
   honoured after start), so each lookup runs in a short-lived `php -n` child (argv array, no shell, host validated against
   `[A-Za-z0-9.-]`) and the parent kills it at the deadline. Parent wall time is therefore bounded by the timeout regardless
   of nameserver behaviour or resolver retries. No PHP CLI binary (or the child cannot start) -> `dns_failed` (never an unbounded
   in-process lookup).
3. `IpGuard::isPublic()` must pass for **every** returned address; one private record (mixed A/AAAA, private first or last,
   AAAA-only) refuses the whole host (`private_ip`, `redirect_to_private` on hops after the first).
4. `CurlTransport` connects to the **first validated IP only**.
5. Headers are inspected before the body is read; the decoded body is streamed under a 2 MB cap.

### DNS pinning (rebinding defence)

cURL gets `CURLOPT_RESOLVE = ["host:port:ip"]` with the validated address while the URL keeps the original hostname. cURL
therefore never asks DNS at connect time, and Host header, TLS SNI and certificate verification still use the hostname. There
is no window between "check" and "connect" in which a second lookup could return a different answer. A fresh connection per
request (`FRESH_CONNECT`, `FORBID_REUSE`) means no connection pool can carry a pin across hosts. After the transfer the peer
reported by cURL (`CURLINFO_PRIMARY_IP`) is compared with the pin (`pin_mismatch`) as defence in depth. Environment proxies
are disabled (`CURLOPT_PROXY=''`) because a proxy would resolve the name itself.

### Redirects

Followed manually, max 5 (the 6th redirect response throws `too_many_redirects`). Every `Location` is resolved against the
current URL (absolute, protocol-relative `//host`, absolute-path, relative, query-only, fragment-only; dot segments removed),
then goes through the full pipeline: normalization, new DNS lookup, IP check, new pin. `https -> http` is refused
(`https_downgrade`); `http -> https` is allowed. A redirect to an IP literal or internal name is `redirect_to_private`.
`Location` values with whitespace/control characters/backslashes are refused (`bad_redirect`). `Refresh` headers and
`<meta http-equiv=refresh>` are never followed (the body is returned as data). A 3xx without `Location` is a
`FetchFailedException`.

### Limits

| Limit | Value |
|---|---|
| Schemes / ports | http, https / 80, 443 (configurable allow-list on `UrlNormalizer`) |
| URL length | 2048 bytes |
| Total time (all hops, incl. DNS) | 10 s monotonic budget for the whole `get()`: each DNS lookup gets `min(2s, remaining)`, each transfer gets the remaining budget as `CURLOPT_TIMEOUT_MS`; exhausted budget -> `timeout`. Connect 5 s |
| Body | 2 MB of **decoded** bytes. Aborts mid-stream even if `Content-Length` is absent or lies; cURL decodes gzip/br/zstd so decompression bombs are bounded too. A declared `Content-Length` over the cap aborts before reading |
| Content types | `text/html`, `application/xhtml+xml`; callers opt into others with the `allowedContentTypes` constructor argument (replaces the default) |
| Request | `User-Agent: {app.name}Bot/1.0 (+{app.url})`; never Cookie/Authorization; no cookie engine; no `.netrc` |

### Reason codes

`UnsafeUrlException`: `bad_scheme`, `userinfo`, `ip_literal`, `blocked_host`, `invalid_host`, `bad_port`, `bad_characters`,
`url_too_long`, `private_ip`, `redirect_to_private`, `too_many_redirects`, `https_downgrade`, `bad_redirect`,
`body_too_large`, `bad_content_type`, `pin_mismatch`. `FetchFailedException`: `timeout`, `connect_failed`, `dns_failed`,
`http_status` (carries `->status`), `bad_redirect`, `transport_error`.

### Showing errors to users

`getMessage()` on both exceptions is for logs and developers and must NEVER be shown to end users. Use `publicMessage()`:
`private_ip`, `redirect_to_private`, `pin_mismatch`, `dns_failed`, `timeout`, `connect_failed`, `transport_error` all yield the
same "We couldn't reach that website.", so a submission form cannot be used to probe internal DNS or ports. Reason codes stay
distinct in exceptions and logs. `CurlTransport` keeps the raw `curl_error()` text out of exception messages (it is logged).

### Only SafeFetcher resolves `HttpTransport`

No class under `app/` other than `SafeFetcher` (plus the interface, `CurlTransport` and the container binding in
`AppServiceProvider`) may reference `HttpTransport`; the architecture test enforces it. Never call a transport directly:
it performs no policy checks.

Blocked attempts are logged at `warning` with `reason` and `host` only (no path, query or body).

## UrlNormalizer rules

- Rejects non-http(s), userinfo, ports outside the allow-list, empty/invalid hosts, trailing dots, whitespace/control
  characters/backslashes, `localhost`, `*.localhost|local|internal|intranet|lan|localdomain|home|corp|home.arpa|arpa|onion`, single-label hosts.
- **All IP-literal hosts are rejected, public ones too.** A submission is a website with a domain name; this kills every
  encoding trick (`2130706433`, `0x7f.0.0.1`, `0177.0.0.1`, `127.1`, `[::1]`, `[::ffff:127.0.0.1]`, fullwidth digits) with one
  rule: a bracketed/colon host, or a host whose last label is all digits or `0x`-hex (every legacy `inet_aton` form).
- IDN hosts go through `idn_to_ascii` (UTS46, non-transitional, STD3, bidi, ContextJ) and are re-validated as ASCII.
- Canonical form: lowercase host, default port dropped, fragment removed, `utm_*`/`fbclid`/`gclid`/`msclkid`/`mc_cid`/`mc_eid`/`ref`/`ref_src`/`igshid`
  removed, remaining query pairs sorted, path at least `/`. SafeFetcher requests the canonical URL, so tracking parameters
  and fragments are never sent and query order may differ from what the user typed.
- `domain` uses an embedded list of common multi-label suffixes (`co.uk`, `com.au`, ...) and hosting platforms
  (`github.io`, `vercel.app`, ...). It is not the full Public Suffix List; use it for grouping/display, not tenant isolation.

## IpGuard

Deny by default; only global unicast is allowed. IPv4 blocks 0/8, 10/8, 100.64/10, 127/8, 169.254/16, 172.16/12, 192.0.0/24,
192.0.2/24, 192.88.99/24, 192.168/16, 198.18/15, 198.51.100/24, 203.0.113/24, 224/4, 240/4 (incl. 255.255.255.255).
IPv6 is allowed only inside 2000::/3, minus 2001::/23 (Teredo, ORCHID, benchmarking), 2001:db8::/32 and 3fff::/20.
`::ffff:a.b.c.d` and 6to4 `2002::/16` are judged by the embedded IPv4. `::/96` IPv4-compatible, `::1`, `fc00::/7`,
`fe80::/10`, `ff00::/8`, NAT64 `64:ff9b::/96` and `64:ff9b:1::/48` fall outside 2000::/3 and are refused. Metadata
addresses `169.254.169.254`, `fd00:ec2::254`, `100.100.100.200` are also listed explicitly. Non-textual or malformed input
(`127.1`, `[::1]`, zone ids, CIDR, whitespace, NUL) returns false.

## Browser-driven fetching (screenshots)

`SafeFetcher` covers HTTP fetches only. The headless browser used for screenshots is a second egress path (it follows
redirects, loads subresources, runs JS), so it has its own layered defence, documented in docs/SCREENSHOTS.md: the app
validates the URL (`UrlNormalizer` + `IpGuard` on every DNS answer) before calling the service; the service re-checks
EVERY browser request (navigation, redirect hops, subresources, WebSockets blocked) against the same range policy
(`screenshot-service/src/ipBlocklist.js` mirrors `IpGuard`); and Chromium's traffic can only leave through a squid proxy
that denies the same ranges on the address it resolved (closing the DNS-rebinding window). Logo/favicon/og-image
candidates are NOT fetched by the browser: they go through `SafeFetcher` with an image-only content-type list.
`SafeFetcher::withLimits()` derives a fetcher with the same DNS/IP/pinning policy and only different content types, size
cap and (shorter) deadline. `CurlScreenshotServiceTransport` is allow-listed in `SsrfArchitectureTest` because it talks to
one fixed, operator-configured internal URL; user URLs only travel in the JSON body.

## Known limitations

- **DNS64 / NAT64:** all NAT64 prefixes are refused, so a host that only has AAAA records synthesised by a DNS64 resolver
  (64:ff9b::/96 answers) cannot be fetched from a NAT64-only network. The deployment has native IPv4, so this is accepted.
- **IPv6 literals / IPv4 spellings:** refused by the normalizer; `IpGuard` is the second wall, but both do rely on the
  host's `inet_pton` accepting only canonical text forms.
- **Only the first validated IP is tried.** If it is unreachable the fetch fails (`connect_failed`) rather than trying the
  next record; this keeps pinning simple and predictable.
- **Resolver view:** we validate what the container's resolver returns and pin to it. Split-horizon DNS that exposes internal
  answers is caught by IpGuard; a resolver that lies about public names is out of scope.
- **Not enforced here:** per-user rate limits and global concurrency caps belong to the calling job/endpoint (Task 9 / 19):
  wrap `SafeFetcher::get` in `RateLimiter`/`Redis::throttle`. SafeFetcher bounds a single call only.
- Response headers are trusted only as hints; the body cap, decoded-byte counting and content-type check are enforced
  locally on every response.
- Egress filtering at the network layer (the compose `egress-proxy` pattern) remains recommended as defence in depth; the
  application-layer guard does not replace firewall rules for metadata endpoints.

## Tests

`tests/Unit/Security`: `IpGuardTest` (100+ cases), `UrlNormalizerTest`, `SafeFetcherTest` (fake DNS + fake transport, no
network), `SystemDnsResolverTest`, `SsrfArchitectureTest` (scans app, routes, database, bootstrap, config and resources/views for curl_*, `Http::`,
Guzzle/Symfony clients, `stream_context_create`, raw sockets, `SoapClient`, and URL-capable functions - `file_get_contents`, `fopen`, `copy`,
`get_headers`, `getimagesize`, `simplexml_load_file`, DOM/XMLReader loaders - with any non-literal or `scheme://` argument; vendor/ is not scanned). Group `network` (excluded by default; `php artisan test --group=network`):
`CurlTransportNetworkTest` (real cURL against a local `php -S` server: pinning, Host header, abort, decoded cap, timeout)
and `SafeFetcherNetworkTest` (real stack REFUSES `http://127.0.0.1:<port>` and the server logs zero hits; public fetch
skipped when offline).

## E2E allow-list (testing only)

The Playwright workflow-A spec (docs/E2E.md) fetches a fixture site that lives on the private compose network, which
SafeFetcher would normally refuse (`private_ip`). A narrow exception exists, and only for that purpose:

- `config('security.fetch_allow_hosts')` is built from the env var `E2E_ALLOW_HOSTS` (comma separated, exact hostnames).
- `App\Support\Security\FetchAllowList::permits($host)` is true ONLY when the app environment is `local` or `testing`
  AND `app.debug` is on AND the host is in that list (exact, case-insensitive match; no wildcards or suffixes). In every other environment
  (production, staging, anything else) the list is ignored whatever the env var says; `tests/Unit/Security/FetchAllowListTest.php`
  asserts this.
- Even then the host may resolve ONLY to RFC1918 (10/8, 172.16/12, 192.168/16) or IPv6 unique-local (fc00::/7) addresses
  (`IpGuard::isPrivateLan`). Loopback, link-local, cloud metadata, CGNAT, 0/8, multicast, reserved and IPv4-mapped IPv6
  stay refused.
- At boot, a non-empty list outside local/testing (or with debug off) is logged at CRITICAL level and cleared.
- docker-compose passes `E2E_ALLOW_HOSTS` only to the `app` and `queue` containers, empty by default.
- It skips only the "resolves to a public address" check. URL normalization (scheme, port 80/443, blocked suffixes, IP
  literals), DNS pinning, per-hop redirect checks (a redirect to a different private host is still refused), size and
  time caps all still apply, and the default is an empty list. SafeFetcher itself is not otherwise loosened.
- Never set `E2E_ALLOW_HOSTS` in a deployed environment.
