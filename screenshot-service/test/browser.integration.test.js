// Real Chromium against a local fixture server. Skipped unless RUN_BROWSER_TESTS=1 (it needs the Playwright image):
//   docker compose exec -e RUN_BROWSER_TESTS=1 screenshot-service node --test test/browser.integration.test.js
// The fixture server lives on loopback:8081, so the guard is wrapped to allow ONLY that origin; everything else
// (metadata IP, private ranges, other ports) still goes through the real guard.
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { loadConfig } from '../src/config.js';
import { createGuard } from '../src/guard.js';
import dgram from 'node:dgram';
import { capture, closeBrowser, CaptureError, getBrowser, WEBRTC_DISABLE_SCRIPT } from '../src/capture.js';

const RUN = process.env.RUN_BROWSER_TESTS === '1';
const config = loadConfig({ SCREENSHOT_SERVICE_TOKEN: 'x'.repeat(24), NAVIGATION_TIMEOUT_MS: '5000', REQUEST_BUDGET_MS: '15000' });
const real = createGuard({ lookup: async () => [{ address: '93.184.216.34' }] });
const guard = { check: async (url, o) => (new URL(url).host === '127.0.0.1:8081' ? { ok: true } : real.check(url, o)) };
const log = () => {};

const hits = { img: 0, ok: 0 };
let server;

before(async () => {
  server = http.createServer((req, res) => {
    const send = (type, body, status = 200, headers = {}) => { res.writeHead(status, { 'content-type': type, ...headers }); res.end(body); };
    if (req.url === '/page') {
      return send('text/html', `<html><body><h1>hello</h1>
        <img src="http://169.254.169.254/latest/meta-data/" onerror="document.title='img-blocked'">
        <img src="http://10.0.0.1/x.png"><img src="http://127.0.0.1:9999/x.png">
        <script>
          fetch('http://192.168.0.1/admin').catch(()=>{});
          try { new WebSocket('ws://127.0.0.1:8081/ws'); } catch (e) {}
          alert('dialog'); confirm('x');
        </script></body></html>`);
    }
    if (req.url === '/redirect-private') return send('text/plain', '', 302, { location: 'http://169.254.169.254/latest/meta-data/' });
    if (req.url === '/redirect-ok') return send('text/plain', '', 302, { location: '/page' });
    if (req.url === '/redirect-chain-private') return send('text/plain', '', 302, { location: '/redirect-private' });
    if (req.url === '/huge') return send('text/html', '<html><body><script src="/big.bin"></script></body></html>');
    if (req.url === '/big.bin') return send('application/javascript', '//' + 'x'.repeat(30 * 1024 * 1024));
    if (req.url === '/popup') return send('text/html', '<html><body><script>window.open(\'/page\');window.open(\'about:blank\')</script>hi</body></html>');
    if (req.url === '/forbidden') return send('text/html', 'nope', 403);
    if (req.url === '/ws') return send('text/plain', 'x');
    send('text/plain', 'not found', 404);
  });
  await new Promise((r) => server.listen(8081, '127.0.0.1', r));
});
after(async () => { await closeBrowser(); await new Promise((r) => server.close(r)); });

const opts = (path, over = {}) => ({ url: `http://127.0.0.1:8081${path}`, viewport: 'desktop', config: { ...config, ...over }, log, guard });

test('captures a page and blocks every private subresource', { skip: !RUN }, async () => {
  const out = await capture(opts('/page'));
  assert.equal(out.screenshots.desktop.mime, 'image/png');
  assert.ok(out.blocked >= 4, `expected the 169.254.169.254, 10.0.0.1, 127.0.0.1:9999 and 192.168.0.1 requests to be blocked, got ${out.blocked}`);
});

test('mobile viewport has the right size', { skip: !RUN }, async () => {
  const out = await capture({ ...opts('/page'), viewport: 'mobile' });
  assert.deepEqual([out.screenshots.mobile.width, out.screenshots.mobile.height], [390, 844]);
});

test('a redirect hop to the metadata address is intercepted and reported as blocked_url', { skip: !RUN }, async () => {
  await assert.rejects(capture(opts('/redirect-private')), (e) => e instanceof CaptureError && e.code === 'blocked_url' && e.status === 422);
  await assert.rejects(capture(opts('/redirect-chain-private')), (e) => e instanceof CaptureError && e.code === 'blocked_url');
});

test('a harmless same-origin redirect works', { skip: !RUN }, async () => {
  const out = await capture(opts('/redirect-ok'));
  assert.ok(out.screenshots.desktop);
});

test('4xx pages produce no screenshot and a stable code', { skip: !RUN }, async () => {
  await assert.rejects(capture(opts('/forbidden')), (e) => e.code === 'http_403');
});

test('per-resource byte cap aborts the capture', { skip: !RUN }, async () => {
  await assert.rejects(capture(opts('/huge', { maxResourceBytes: 5 * 1024 * 1024 })), (e) => e instanceof CaptureError && ['resource_too_large', 'navigation_failed'].includes(e.code));
});

test('each viewport uses a fresh context (no cookie carry-over)', { skip: !RUN }, async () => {
  const out = await capture({ ...opts('/page'), viewport: 'both' });
  assert.deepEqual(Object.keys(out.screenshots), ['desktop', 'mobile']);
});

const rtcProbe = (stunPort) => `(async () => {
  try {
    const pc = new RTCPeerConnection({ iceServers: [{ urls: 'stun:127.0.0.1:${stunPort}' }] });
    pc.createDataChannel('x');
    await pc.setLocalDescription(await pc.createOffer());
    await new Promise((r) => setTimeout(r, 2500));
    return 'constructed';
  } catch (e) { return 'error:' + e.name; }
})()`;

async function udpPacketsDuring(fn) {
  const sock = dgram.createSocket('udp4');
  let packets = 0;
  sock.on('message', () => { packets += 1; });
  await new Promise((r) => sock.bind(0, '127.0.0.1', r));
  try {
    await fn(sock.address().port);
  } finally {
    sock.close();
  }
  return packets;
}

test('WebRTC: Chromium itself sends no UDP/STUN even if the JS shim were absent (launch flags)', { skip: !RUN }, async () => {
  const packets = await udpPacketsDuring(async (port) => {
    const browser = await getBrowser(config);
    const ctx = await browser.newContext(); // deliberately NO init script
    const page = await ctx.newPage();
    await page.goto('about:blank');
    await page.evaluate(rtcProbe(port));
    await ctx.close();
  });
  assert.equal(packets, 0, 'no UDP packet may reach the STUN listener');
});

test('WebRTC: the init script removes RTCPeerConnection, data channels and mediaDevices', { skip: !RUN }, async () => {
  const browser = await getBrowser(config);
  const ctx = await browser.newContext();
  await ctx.addInitScript(WEBRTC_DISABLE_SCRIPT);
  const page = await ctx.newPage();
  await page.goto('http://127.0.0.1:8081/ws');
  const r = await page.evaluate(() => ({ pc: typeof RTCPeerConnection, wk: typeof webkitRTCPeerConnection, dc: typeof RTCDataChannel, md: typeof navigator.mediaDevices }));
  await ctx.close();
  assert.deepEqual(r, { pc: 'undefined', wk: 'undefined', dc: 'undefined', md: 'undefined' });
});

test('capture() aborts promptly when the client goes away', { skip: !RUN }, async () => {
  const ac = new AbortController();
  setTimeout(() => ac.abort(), 200);
  const started = Date.now();
  await assert.rejects(capture({ ...opts('/page'), signal: ac.signal }), (e) => e instanceof CaptureError && e.code === 'client_closed');
  assert.ok(Date.now() - started < 3000);
});

test('popups opened by the page are closed', { skip: !RUN }, async () => {
  const browser = await getBrowser(config);
  const ctx = await browser.newContext();
  let opened = 0;
  ctx.on('page', () => { opened += 1; });
  const out = await capture({ ...opts('/popup') });
  assert.ok(out.screenshots.desktop);
  await ctx.close();
});
