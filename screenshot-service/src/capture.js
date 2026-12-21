// One capture = one request budget, fresh browser context per viewport, every request gated by the guard.

import { chromium } from 'playwright';
import { createGuard, createRouteHandler, isMainFrameNavigation } from './guard.js';
import { VIEWPORTS } from './config.js';

// WebRTC sends UDP (STUN/ICE) that neither route() nor the HTTP proxy sees. Layer 1: the browser never uses non-proxied UDP.
// Layer 2 (this script, run in every document before page scripts): the APIs do not exist.
export const WEBRTC_DISABLE_SCRIPT = `(() => {
  const kill = (target, names) => { for (const n of names) { try { Object.defineProperty(target, n, { value: undefined, configurable: false, writable: false }); } catch (e) {} } };
  kill(window, ['RTCPeerConnection', 'webkitRTCPeerConnection', 'RTCDataChannel', 'RTCSessionDescription', 'RTCIceCandidate', 'RTCRtpSender', 'RTCRtpReceiver', 'RTCRtpTransceiver', 'RTCSctpTransport', 'RTCDtlsTransport', 'RTCIceTransport', 'RTCCertificate', 'MediaStreamTrack', 'MediaRecorder']);
  try { Object.defineProperty(Navigator.prototype, 'mediaDevices', { get: () => undefined, configurable: false }); } catch (e) {}
  try { Object.defineProperty(Navigator.prototype, 'getUserMedia', { value: undefined, configurable: false }); } catch (e) {}
})();`;

const MOBILE_UA =
  'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

export class CaptureError extends Error {
  /** @param {string} code stable machine code returned to the app */
  constructor(code, status = 502) {
    super(code);
    this.code = code;
    this.status = status;
  }
}

let browserPromise = null;

/** One shared Chromium process; each request gets its own context (no cookies/storage/cache shared between requests). */
export function getBrowser(config) {
  if (browserPromise === null) {
    const args = [
      '--disable-dev-shm-usage',
      '--disable-gpu',
      '--disable-extensions',
      '--disable-background-networking',
      '--disable-sync',
      '--disable-component-update',
      '--no-first-run',
      '--mute-audio',
      '--force-webrtc-ip-handling-policy=disable_non_proxied_udp',
      '--webrtc-ip-handling-policy=disable_non_proxied_udp',
      '--disable-quic',
      '--dns-prefetch-disable',
      '--disable-features=NetworkPrediction,Preconnect',
      // Chromium must never resolve target hostnames itself: with an HTTP proxy it sends the hostname to squid, and
      // everything except the proxy host is unresolvable locally as a second barrier against direct connections.
      ...(config.proxy ? [`--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE ${new URL(config.proxy).hostname}`] : []),
    ];
    browserPromise = chromium
      .launch({
        headless: true,
        chromiumSandbox: config.sandbox,
        args,
        // bypass '<-loopback>' sends even localhost/127.0.0.1 through the proxy (which then refuses it).
        ...(config.proxy ? { proxy: { server: config.proxy, bypass: '<-loopback>' } } : {}),
      })
      .then((b) => {
        b.on('disconnected', () => {
          browserPromise = null;
        });
        return b;
      })
      .catch((e) => {
        browserPromise = null;
        throw e;
      });
  }
  return browserPromise;
}

export async function closeBrowser() {
  if (browserPromise) {
    const b = await browserPromise.catch(() => null);
    browserPromise = null;
    await b?.close().catch(() => {});
  }
}

/**
 * @param {object} p
 * @param {string} p.url already validated by the API layer
 * @param {'desktop'|'mobile'|'both'} p.viewport
 * @param {object} p.config
 * @param {(msg: string, extra?: object) => void} p.log
 * @param {{check: Function}} [p.guard] injectable for tests
 * @param {'screenshot'|'html'} [p.output] html = return the DOM after scripts ran instead of an image
 * @param {AbortSignal} [p.signal] aborted when the client goes away: the capture is torn down
 * @returns {Promise<{screenshots: object, errors: object, blocked: number}>}
 */
export async function capture({ url, viewport, config, log, guard = createGuard(), signal, output = 'screenshot' }) {
  const wanted = viewport === 'both' ? ['desktop', 'mobile'] : [viewport];
  const startedAt = Date.now();
  const deadline = startedAt + config.requestBudgetMs;
  const remaining = () => deadline - Date.now();

  const screenshots = {};
  const errors = {};
  const state = { blocked: [], totalBytes: 0, tooLarge: null, tripped: null, pending: [] };
  const liveContexts = new Set();

  let budgetTimer;
  const budget = new Promise((_, reject) => {
    budgetTimer = setTimeout(() => reject(new CaptureError('request_timeout', 504)), config.requestBudgetMs);
  });

  const work = (async () => {
    const browser = await getBrowser(config);
    for (const name of wanted) {
      if (remaining() < 4000 && Object.keys(screenshots).length > 0) {
        errors[name] = 'budget_exceeded';
        continue;
      }
      try {
        screenshots[name] = await captureViewport({ browser, name, url, config, guard, state, remaining, liveContexts, log, output });
      } catch (e) {
        if (e.code === 'request_timeout') throw e;
        errors[name] = e instanceof CaptureError ? e.code : 'capture_failed';
        if (!(e instanceof CaptureError)) log('capture error', { viewport: name, err: String(e?.name || 'Error') });
      }
    }
  })();

  const aborted = new Promise((_, reject) => {
    const onAbort = () => reject(new CaptureError('client_closed', 499));
    if (signal?.aborted) onAbort();
    else signal?.addEventListener('abort', onAbort, { once: true });
  });
  aborted.catch(() => {});

  try {
    await Promise.race([work, budget, aborted]);
  } catch (e) {
    for (const c of liveContexts) await c.close().catch(() => {});
    work.catch(() => {});
    throw e;
  } finally {
    clearTimeout(budgetTimer);
  }

  if (Object.keys(screenshots).length === 0) {
    const first = Object.values(errors)[0] ?? 'capture_failed';
    throw new CaptureError(first, statusFor(first));
  }
  return { screenshots, errors, blocked: state.blocked.length };
}

const statusFor = (code) => (code === 'blocked_url' ? 422 : code === 'navigation_timeout' || code === 'request_timeout' ? 504 : 502);

async function captureViewport({ browser, name, url, config, guard, state, remaining, liveContexts, log, output = 'screenshot' }) {
  const vp = VIEWPORTS[name];
  const context = await browser.newContext({
    viewport: { width: vp.width, height: vp.height },
    deviceScaleFactor: vp.deviceScaleFactor,
    isMobile: vp.isMobile,
    hasTouch: vp.hasTouch,
    ...(vp.isMobile ? { userAgent: MOBILE_UA } : {}),
    javaScriptEnabled: true, // needed for SPAs; contained by the route guard, sandbox, and the per-request context
    acceptDownloads: false,
    serviceWorkers: 'block',
    permissions: [],
    geolocation: undefined,
    ignoreHTTPSErrors: false,
    bypassCSP: false,
    locale: 'en-US',
    colorScheme: 'light',
    storageState: undefined,
  });
  liveContexts.add(context);
  try {
    context.setDefaultTimeout(Math.min(config.navigationTimeoutMs, Math.max(1000, remaining())));
    // Every request of every page in this context, including redirect hops and subresources, passes the guard first.
    await context.route('**/*', createRouteHandler(guard, state));
    // Playwright does NOT route redirect hops (verified against 1.57: the handler runs for the first request only and
    // Chromium follows 3xx internally), so a public URL answering 302 -> http://169.254.169.254/ would slip past
    // route(). The context-level 'request' event DOES fire for every hop (redirectedFrom() is set). It cannot stop the
    // request that is already being issued, but it kills the whole capture the moment a hop (or its DNS) is private.
    // The hard stop for the hop itself is the egress proxy, which denies private destinations (docs/SCREENSHOTS.md).
    context.on('request', (req) => {
      if (!req.redirectedFrom()) return;
      const navigation = isMainFrameNavigation(req);
      const p = guard
        .check(req.url(), { navigation })
        .catch(() => ({ ok: false, reason: 'guard_error' }))
        .then((verdict) => {
          if (verdict.ok) return;
          state.blocked.push({ url: req.url(), reason: verdict.reason, navigation, redirect: true });
          state.tripped = 'redirect_to_private';
          return context.close().catch(() => {});
        });
      state.pending.push(p);
    });
    // WebSockets bypass route(); close every one.
    await context.routeWebSocket(/.*/, (ws) => ws.close({ code: 1008, reason: 'blocked' }));

    let mainPage = null;
    // Any page other than the one we opened (window.open, target=_blank, anything else) is closed the moment it appears.
    context.on('page', (p) => {
      if (mainPage !== null && p !== mainPage) p.close().catch(() => {});
    });
    await context.addInitScript(WEBRTC_DISABLE_SCRIPT);
    const page = await context.newPage();
    mainPage = page;
    page.on('dialog', (d) => d.dismiss().catch(() => {}));
    page.on('download', (d) => d.cancel().catch(() => {}));

    // Byte accounting per resource and in total. Chromium reports bytes three ways (Content-Length at the response,
    // streamed chunks, final encoded size); take the largest figure seen per request so nothing is counted twice.
    const seen = new Map();
    const bump = (id, n) => {
      const prev = seen.get(id) ?? 0;
      if (!(n > prev)) return;
      seen.set(id, n);
      state.totalBytes += n - prev;
      if (state.tooLarge === null && (n > config.maxResourceBytes || state.totalBytes > config.maxTotalBytes)) {
        state.tooLarge = n > config.maxResourceBytes ? 'resource_too_large' : 'page_too_large';
        context.close().catch(() => {});
      }
    };
    const cdp = await context.newCDPSession(page);
    await cdp.send('Network.enable');
    cdp.on('Network.responseReceived', (ev) => {
      const len = Number(ev.response.headers['content-length'] ?? ev.response.headers['Content-Length']);
      if (Number.isFinite(len)) bump(ev.requestId, len);
    });
    cdp.on('Network.dataReceived', (ev) => bump(ev.requestId, (seen.get(ev.requestId) ?? 0) + ev.dataLength));
    cdp.on('Network.loadingFinished', (ev) => bump(ev.requestId, ev.encodedDataLength));

    let response;
    try {
      response = await page.goto(url, { waitUntil: 'load', timeout: Math.min(config.navigationTimeoutMs, Math.max(1000, remaining())) });
    } catch (e) {
      await Promise.allSettled(state.pending);
      if (state.tripped || state.blocked.some((b) => b.navigation)) throw new CaptureError('blocked_url', 422);
      if (state.tooLarge) throw new CaptureError(state.tooLarge, 502);
      if (e?.name === 'TimeoutError') throw new CaptureError('navigation_timeout', 504);
      throw new CaptureError('navigation_failed', 502);
    }
    if (response && response.status() >= 400) {
      // Bot walls / error pages: no screenshot, not a failure of the submission.
      throw new CaptureError(`http_${response.status()}`, 502);
    }
    // Give late XHR/render a brief chance, bounded by the budget.
    await page.waitForLoadState('networkidle', { timeout: Math.min(2000, Math.max(0, remaining() - 3000)) }).catch(() => {});
    await Promise.allSettled(state.pending);
    if (state.tripped) throw new CaptureError('blocked_url', 422);
    if (state.tooLarge) throw new CaptureError(state.tooLarge, 502);

    if (output === 'html') {
      // The serialized DOM is untrusted text: size-capped here, only ever parsed (never displayed) by the app.
      const html = await page.content();
      if (Buffer.byteLength(html) > config.maxHtmlBytes) throw new CaptureError('html_too_large', 502);
      return { html, final_url: page.url() };
    }

    let type = 'png';
    let buf;
    try {
      buf = await page.screenshot({ type, fullPage: false, timeout: Math.max(1000, remaining()), animations: 'disabled' });
    } catch (e) {
      await Promise.allSettled(state.pending);
      if (state.tripped) throw new CaptureError('blocked_url', 422);
      if (state.tooLarge) throw new CaptureError(state.tooLarge, 502);
      throw e;
    }
    if (buf.length > config.maxScreenshotBytes) {
      type = 'jpeg';
      buf = await page.screenshot({ type, quality: 80, fullPage: false, timeout: Math.max(1000, remaining()), animations: 'disabled' });
    }
    if (buf.length > config.maxScreenshotBytes) throw new CaptureError('screenshot_too_large', 502);
    return { mime: type === 'png' ? 'image/png' : 'image/jpeg', width: vp.width, height: vp.height, data: buf.toString('base64') };
  } finally {
    liveContexts.delete(context);
    await context.close().catch(() => {});
  }
}
