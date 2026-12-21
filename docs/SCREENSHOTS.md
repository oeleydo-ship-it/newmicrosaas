# Screenshots and image assets

Part of the `capturing` stage of the extraction pipeline (docs/EXTRACTION.md): a headless Chromium renders the submitted
site at two viewports, and the logo/og-image/favicon candidates are fetched, re-encoded and stored privately.

A headless browser pointed at a user-supplied URL follows redirects, loads subresources and runs the page's JavaScript.
That makes it the riskiest egress path in the platform, so it is isolated and defended in layers.

## Architecture

```
                         compose networks (all three `internal` except `egress`)

  +-------------------+  screenshot_api (internal)   +--------------------------+
  | queue (Horizon)   |----------------------------->| screenshot-service       |
  | (also on default: |  POST /capture               |  Node + Playwright       |
  |  pg, redis, s3)   |  X-Screenshot-Token          |  Chromium, non-root,     |
  +-------------------+                              |  sandbox ON, no creds    |
                                                     +------------+-------------+
                                                                  | screenshot_egress (internal)
                                           HTTP(S) via proxy      |        DNS
                                          +-----------------------+------+-------------+
                                          v                              v
                                  +----------------+            +----------------+
                                  | egress-proxy   |            | screenshot-dns |
                                  | squid, denies  |            | CoreDNS fwd    |
                                  | private ranges |            +-------+--------+
                                  +-------+--------+                    |
                                          |        egress (internet)    |
                                          v                             v
                                       the internet                 1.1.1.1 / 9.9.9.9
```

- `screenshot-service` is on `screenshot_api` and `screenshot_egress` only. It is NOT on `default`, so it cannot reach
  postgres, redis, minio, meilisearch or the web `app` container (verified: those names do not resolve from the service),
  and it has no published host port. Only the `queue` worker, where extraction jobs run, shares `screenshot_api` with it.
- `screenshot_api` and `screenshot_egress` are `internal` networks: no route to the internet. The only way out for
  Chromium is the squid proxy; the only way to resolve names is the DNS forwarder (Docker's embedded resolver cannot
  reach upstream resolvers from an internal network, which is why `screenshot-dns` exists).
- The service never writes shared storage and holds no storage credentials. It returns base64 PNG/JPEG bytes in the
  HTTP response; the app optimizes and stores them (`OptimizeImages`).

## Request flow

1. `RunExtraction` fetched the page with `SafeFetcher`; `HttpScreenshotCapturer::capture($finalUrl)` gets the final URL.
2. **App-side gate:** `UrlNormalizer` (strict grammar, no IP literals, no userinfo) then DNS resolution, and EVERY answer
   must pass `IpGuard` (public unicast only). Otherwise `screenshot_error = unsafe_url` and the service is never called.
3. One call, `POST /capture {url, viewport: "both", request_id}` with header `X-Screenshot-Token` (timeout 30s).
4. The service validates the payload (exactly those three fields), compares the token in constant time, applies the guard
   to the URL again, then renders desktop (1440x900) and mobile (390x844) sequentially, each in a fresh browser context.
5. The app re-encodes both to WebP (q80) plus a 640px-wide desktop thumbnail and stores them.

## Defences (all of them are required)

| # | Defence | Where |
|---|---|---|
| a | Internal-only service, no published port; shared secret header, constant-time compare (SHA-256 both sides, `timingSafeEqual`); accepts ONLY `{url, viewport, request_id}`, rejects other fields, non-JSON, bodies over 4KB; rejects non-http(s) URLs (422 `blocked_url`). Refuses to start without a 16+ char token. | `screenshot-service/src/server.js` |
| b | App validates and resolves the URL (`UrlNormalizer` + `IpGuard`) BEFORE calling the service, and passes the URL `SafeFetcher` ended on. | `HttpScreenshotCapturer` |
| c1 | EVERY browser request goes through `context.route('**/*')`: the navigation, subresources, iframes, fetch/XHR (redirect hops are the exception, see "Redirect hops" below). The guard resolves the hostname (all answers must be public), blocks IPv4 and IPv6 private/loopback/link-local/CGNAT/multicast/reserved space incl. IPv4-mapped IPv6, 6to4, fd00::/8, `::1`, `0.0.0.0/8`, 100.64/10 and the metadata addresses; only http/https (plus `data:`/`blob:` page-internal resources, never as a navigation target) and only ports 80/443; no userinfo URLs. Fail closed on DNS errors and timeouts. | `src/guard.js`, `src/ipBlocklist.js` |
| c1b | Redirect hops: Playwright does NOT run route handlers for hops (verified on 1.57), so a context-level `request` event "tripwire" re-checks every hop (`redirectedFrom()`) and kills the capture (`blocked_url`) the moment a hop is non-public; the hard stop for the hop itself is squid (c3). The service refuses to start without `EGRESS_PROXY_URL` (override only with `ALLOW_DIRECT_EGRESS=true`). | `src/capture.js`, `src/server.js` |
| c2 | WebSockets (`routeWebSocket`) are all closed; service workers blocked; downloads disabled and cancelled; any page other than the one we opened is closed on creation (`context.on('page')`); JS dialogs dismissed; no permissions, no geolocation. **WebRTC** (UDP/STUN/ICE is invisible to `route()` and to squid): Chromium runs with `--force-webrtc-ip-handling-policy=disable_non_proxied_udp` (+ `--webrtc-ip-handling-policy`), `--disable-quic`, `--dns-prefetch-disable`, and an init script deletes `RTCPeerConnection`, `RTCDataChannel`, `navigator.mediaDevices` etc. in every document. Measured: without the flag a STUN probe delivered 4 UDP packets to a loopback listener, with it 0. | `src/capture.js` |
| c3 | Chromium's egress is forced through squid (`--proxy-server`, `<-loopback>` so even loopback is proxied) and Chromium may not resolve any name except the proxy (`--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE egress-proxy`). Squid denies ports other than 80/443, raw-IP hosts and the same private/reserved ranges (v4 and v6) on the address IT resolved. | `docker/egress-proxy/squid.conf` |
| d | Navigation timeout 15s; whole request 22s (hard `Promise.race` that closes every context); one page at a time per request; global concurrency 2 (`SCREENSHOT_MAX_CONCURRENCY`, extra requests wait 3s then get 429 `busy`); per-resource 10MB and total 25MB counted from CDP `Network.dataReceived` (breach closes the context, error `resource_too_large`/`page_too_large`); screenshot cap 8MB (falls back to JPEG); fresh context per viewport per request (no cookies, storage or cache carried over); `--disable-dev-shm-usage`; container: non-root `pwuser`, all capabilities dropped, `no-new-privileges`, read-only root fs, 2GB memory, 2 CPUs, 512 pids. | `src/capture.js`, `docker-compose.yml` |
| e | Output is bytes in the HTTP response. The app validates the base64, the magic bytes and the size, then `ImageOptimizer` re-encodes. | `HttpScreenshotCapturer`, `ImageOptimizer` |

Why a sandbox-on, non-root Chromium: see "Chromium sandbox" below.

### Redirect hops

A public URL that answers `302 Location: http://169.254.169.254/...` is the classic SSRF bypass. Findings while building
this: `page.route()` / `context.route()` run for the first request only; Chromium follows 3xx internally and the handler
is not called for the hop (a script against Playwright 1.57 confirmed it: the handler logged one request while the
browser went on to the redirect target). What does fire for every hop is the context-level `request` event. So:

1. the egress proxy refuses the private destination on the wire, whatever the browser does (authoritative; it is why
   the proxy cannot be optional);
2. the tripwire sees the hop immediately, aborts the capture and reports `blocked_url` instead of a vague
   `navigation_failed`;
3. the app-side check and the service's first-request check already ensured the URL you start from is public.

`test/browser.integration.test.js` (real Chromium, run with `RUN_BROWSER_TESTS=1`) covers a hop to the metadata address
and a chain of hops.

### Residual risk: DNS rebinding

Between the service's own DNS check (layer c1) and Chromium opening the connection, a malicious authoritative server
could change its answer from a public to a private address (TTL 0 rebinding). The service check alone cannot close that
window. It is closed by the proxy: Chromium sends the hostname to squid, squid resolves it, applies the `dst` ACL to the
address it is about to connect to, and connects to that same address; there is no second resolution by a different
component in between. Chromium itself cannot resolve names (`--host-resolver-rules`) and has no direct route
(`internal` network), so a bypass would need a Chromium sandbox escape. Remaining gaps, accepted:

- squid's own resolve-then-connect is not atomic in theory; it uses its internal DNS cache for both steps in practice.
- A browser 0-day with sandbox escape could use the container's network position: it can reach the proxy, the DNS
  forwarder and the queue worker's container on `screenshot_api` (Horizon listens on no port, so nothing to talk to);
  it cannot reach databases, Redis, storage or the web app. Docker networks are not directional: the service CAN
  open connections to anything listening in the queue container, so never run a listener there.
- Byte accounting uses CDP events on the main page session; responses inside out-of-process iframes are not counted
  (they are still bounded by the 22s budget and the container memory/CPU limits).
- DNS can be used as a covert channel via the forwarder (names are forwarded to 1.1.1.1/9.9.9.9).
- JavaScript runs. A hostile page can burn the per-request CPU/time budget (bounded by 22s and the container limits) or
  fingerprint the service's public IP.

## Chromium sandbox

Playwright launches Chromium with `chromiumSandbox: true` (set explicitly: the Playwright default is off) as the
unprivileged `pwuser`. Under Docker's default seccomp profile the sandbox cannot start ("Chromium sandboxing failed!"):
its user-namespace sandbox needs `clone`/`unshare(CLONE_NEWUSER)`, `setns` and `mount`, which that profile only allows
with `CAP_SYS_ADMIN`. Rather than turn the sandbox off or add the capability, the service runs with
`screenshot-service/seccomp.json`, an ALLOW-list (default action `ERRNO`): the Docker default allow-list syscall set
plus only what Chromium's namespace sandbox needs (`clone`, `unshare`, `setns`, `chroot`, unconditionally; Docker allows
them only with flags/capabilities we deliberately do not grant). Not allowed, and asserted by `test/seccomp.test.js`:
`mount`, `umount2`, `pivot_root`, `io_uring_*`, `fsopen/fsconfig/fsmount/fspick/open_tree/move_mount/mount_setattr`,
`ptrace`, `process_vm_*`, `bpf`, `perf_event_open`, keyring calls, `userfaultfd`, kexec/module/reboot/swap, time setting,
handle-based file access, `landlock_*`. `clone3` returns ENOSYS so glibc falls back to `clone`.

Provenance: the base set was reproduced from the moby default profile (Docker 27) from memory/knowledge and checked
empirically (full browser suite, live captures, sandbox launch); it was NOT downloaded verbatim. When upgrading Docker,
diff it against `moby/profiles/seccomp/default.json` and re-run the tests. Verified in the running container:
`Seccomp: 2`, `NoNewPrivs: 1`, `CapEff: 0`, every Chromium process (zygote and renderers) carries seccomp 2 and
no-new-privs, and `unshare -Urm mount ...` is refused. Further compensations: `cap_drop: ALL`, `no-new-privileges`,
non-root user, read-only root filesystem (only `/tmp` tmpfs writable), no published port, internal-only networks,
memory/CPU/pid limits. If a host kernel forbids unprivileged user namespaces, `CHROMIUM_SANDBOX=false` is the last resort
and must be recorded as an exception in the deployment docs.

The image is `mcr.microsoft.com/playwright:v1.57.0-noble`, pinned by tag (the `playwright` npm version in
`package.json` must match it); it ships a newer Node than 22 (24.x at the time of writing).

## Image processing (`ImageOptimizer`, `OptimizeImages`)

- Screenshots: sniffed by magic bytes (the declared type is never trusted), cap 10MB input, header-checked dimensions,
  re-encoded to WebP q80 (metadata gone), plus a 640px-wide thumbnail of the desktop shot.
- Candidates (logo = JSON-LD logo / apple-touch-icon, og:image, favicon): at most 3 distinct URLs, fetched ONLY through
  `SafeFetcher::withLimits()` (same DNS/IP/pinning policy, content types `image/png|jpeg|webp|gif|x-icon|vnd.microsoft.icon`,
  2MB cap, per-fetch deadline min(10s, remaining budget)). All candidates share a 20s budget; nothing starts with under 1s left.
- **SVG is never accepted** (script/XXE risk): URLs ending in `.svg` are skipped without a request, `image/svg+xml`
  responses are refused by the content-type list, and SVG bodies sent under another type are refused by the sniff.
  Every refusal is recorded in `assets.skipped` with a reason.
- **Decompression bombs:** dimensions are read from the file header (`getimagesizefromstring`; ICO entries are parsed by
  hand) and anything over 4096 on either edge is rejected before a pixel buffer is allocated.
- **Polyglots / metadata:** everything is decoded and re-encoded; trailing HTML/zip bytes and EXIF/XMP do not survive.
- ICO (PNG or BMP payload) is decoded by `ImageOptimizer` itself because GD has no ICO reader; GIF must be a single frame (the block structure is walked without decoding; more than one image descriptor = `animated_gif`, a frame outside the logical screen = `bad_dimensions`), decoded first-frame-only (`decodeAnimation: false`). Decoded pixels are capped at 16.7M and a memory-headroom check runs before every decode.
- Logos are scaled down (never up) to 512px, og images to 1200px.
- Logo choice: JSON-LD logo/apple-touch-icon >= 128px, then og image >= 128px, then favicon, then any remaining
  candidate; the choice and its reason are stored in `assets.chosen_logo`.

### Storage

Disk `s3` (MinIO in dev, bucket `AWS_BUCKET`, auto-created by `MINIO_DEFAULT_BUCKETS`), objects written with private
visibility at `submissions/{submission_id}/{kind}-{first 16 hex of sha256 of the WebP bytes}.webp`, kinds
`screenshot-desktop`, `screenshot-desktop-thumb`, `screenshot-mobile`, `logo`, `og-image`, `favicon`. Keys are
deterministic, so a retry rewrites the same objects. Nothing is public-read: images are meant to be served through a
controller or temporary signed URLs. Paths, dimensions and byte sizes go into `extraction_results.assets` (jsonb);
`extraction_jobs.screenshot_error` holds the capture error code.

Timing: the app waits 30s. The service's worst case is DNS pre-check 3s + queue wait 3s + budget 22s = 28s. When the client
disconnects (timeout, worker killed) the service aborts the capture and closes its browser contexts. The HTTP server
listens on 0.0.0.0 inside the container; the container is attached only to the two internal networks and publishes no
port, so the listening interface is not reachable from outside those networks.

## Limits summary

| Limit | Value |
|---|---|
| App to service timeout | 30s |
| Service request budget / navigation timeout | 22s / 15s |
| Service concurrency | 2 (env), 3s queue wait |
| Per-resource / total bytes in the browser | 10MB / 25MB |
| Screenshot bytes | 8MB (PNG, falls back to JPEG) |
| Candidate images | 3 URLs, 2MB each, 4096x4096 max, 20s shared budget, 10s per fetch |
| `RunExtraction::$timeout` / queue `retry_after` | 180s / 240s |

## Operating it

```
# .env: SCREENSHOT_SERVICE_TOKEN=<16+ random chars>, SCREENSHOT_SERVICE_URL=http://screenshot-service:3000
docker compose up -d --build screenshot-service      # also starts egress-proxy and screenshot-dns
docker build --target test -t screenshot-service-test screenshot-service   # tests are NOT in the production image
docker run --rm --user pwuser --cap-drop ALL --security-opt no-new-privileges --security-opt seccomp=screenshot-service/seccomp.json \
  --tmpfs /tmp:size=512m,mode=1777 -e RUN_BROWSER_TESTS=1 screenshot-service-test      # unit + real-Chromium tests (drop the env to skip the browser ones)
docker compose exec app php artisan test --group=network --filter=ScreenshotServiceNetwork   # live smoke test
```

Without a token the service refuses to start and the app uses the null capturer: submissions work, just without
screenshots.

## Rendered HTML (`POST /render`)
Same body, token, SSRF guard, budgets and sandbox as `/capture`, for one viewport. Returns `{request_id, html, final_url}`: the DOM after scripts ran, at most `MAX_HTML_BYTES` (4 MB). The app only parses this HTML for the SEO tools (`App\Domain\Tools\Services\PageRenderer`); it is never shown to a visitor.
