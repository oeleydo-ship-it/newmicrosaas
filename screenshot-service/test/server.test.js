import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { createServer, tokenMatches, validatePayload, createLimiter } from '../src/server.js';
import { loadConfig } from '../src/config.js';
import { CaptureError } from '../src/capture.js';

const TOKEN = 'test-token-0123456789abcdef';
const config = loadConfig({ SCREENSHOT_SERVICE_TOKEN: TOKEN, SCREENSHOT_MAX_CONCURRENCY: '1', SCREENSHOT_QUEUE_WAIT_MS: '50' });
const publicGuard = () => ({ check: async (u) => (u.includes('private') ? { ok: false, reason: 'private_ip' } : { ok: true }) });

let server;
let base;
let capture;
let release;

before(async () => {
  server = createServer(config, { capture: (a) => capture(a), guardFactory: publicGuard });
  await new Promise((r) => server.listen(0, '127.0.0.1', r));
  base = `http://127.0.0.1:${server.address().port}`;
});
after(() => new Promise((r) => server.close(r)));

const body = (over = {}) => JSON.stringify({ url: 'https://example.com/', viewport: 'both', request_id: 'req_12345678', ...over });
const post = (b, headers = {}) => fetch(`${base}/capture`, { method: 'POST', headers: { 'content-type': 'application/json', 'x-screenshot-token': TOKEN, ...headers }, body: b });

test('GET /health is open and cheap', async () => {
  const r = await fetch(`${base}/health`);
  assert.equal(r.status, 200);
  assert.equal((await r.json()).status, 'ok');
});

test('requires the shared secret (missing and wrong)', async () => {
  capture = async () => { throw new Error('must not be called'); };
  assert.equal((await post(body(), { 'x-screenshot-token': '' })).status, 401);
  assert.equal((await post(body(), { 'x-screenshot-token': 'wrong' })).status, 401);
  const r = await fetch(`${base}/capture`, { method: 'POST', headers: { 'content-type': 'application/json' }, body: body() });
  assert.equal(r.status, 401);
});

test('tokenMatches is exact and handles odd input', () => {
  assert.equal(tokenMatches(TOKEN, TOKEN), true);
  assert.equal(tokenMatches(TOKEN + 'x', TOKEN), false);
  assert.equal(tokenMatches('', TOKEN), false);
  assert.equal(tokenMatches(undefined, TOKEN), false);
  assert.equal(tokenMatches('anything', ''), false);
});

test('accepts only {url, viewport, request_id}', () => {
  assert.equal(validatePayload({ url: 'https://a.test/', viewport: 'desktop', request_id: 'abcdefgh' }).ok, true);
  for (const bad of [
    null, [], 'x', {},
    { url: 'https://a.test/', viewport: 'desktop' },
    { url: 'https://a.test/', viewport: 'desktop', request_id: 'abcdefgh', extra: 1 },
    { url: 'https://a.test/', viewport: 'tablet', request_id: 'abcdefgh' },
    { url: 'https://a.test/', viewport: 'desktop', request_id: 'short' },
    { url: 'https://a.test/', viewport: 'desktop', request_id: 'bad id with spaces' },
    { url: 5, viewport: 'desktop', request_id: 'abcdefgh' },
    { url: 'https://a.test/' + 'a'.repeat(3000), viewport: 'desktop', request_id: 'abcdefgh' },
    { url: 'not a url', viewport: 'desktop', request_id: 'abcdefgh' },
  ]) {
    assert.equal(validatePayload(bad).ok, false, JSON.stringify(bad)?.slice(0, 60));
  }
});

test('rejects non-http(s) URLs with 422 and never starts the browser', async () => {
  capture = async () => { throw new Error('must not be called'); };
  for (const u of ['file:///etc/passwd', 'ftp://example.com/', 'javascript:alert(1)', 'data:text/html,hi']) {
    const r = await post(body({ url: u }));
    assert.equal(r.status, 422, u);
    assert.equal((await r.json()).error, 'blocked_url');
  }
});

test('rejects a private target before any browser work', async () => {
  capture = async () => { throw new Error('must not be called'); };
  const r = await post(body({ url: 'http://private.example/' }));
  assert.equal(r.status, 422);
  assert.equal((await r.json()).error, 'blocked_url');
});

test('rejects unknown fields, bad JSON, wrong content-type and oversized bodies', async () => {
  capture = async () => { throw new Error('must not be called'); };
  assert.equal((await post(body({ cookies: 'a=b' }))).status, 400);
  assert.equal((await post('{nope')).status, 400);
  assert.equal((await post(body(), { 'content-type': 'text/plain' })).status, 415);
  assert.equal((await post(JSON.stringify({ url: 'https://example.com/' + 'a'.repeat(9000) }))).status, 413);
});

test('returns screenshots from the capture function', async () => {
  capture = async ({ url, viewport }) => ({ screenshots: { desktop: { mime: 'image/png', width: 1440, height: 900, data: 'AAAA' } }, errors: { mobile: 'navigation_timeout' }, blocked: 0, _seen: [url, viewport] });
  const r = await post(body());
  assert.equal(r.status, 200);
  const j = await r.json();
  assert.equal(j.request_id, 'req_12345678');
  assert.equal(j.screenshots.desktop.mime, 'image/png');
  assert.deepEqual(j.errors, { mobile: 'navigation_timeout' });
});

test('maps capture errors to stable codes and statuses', async () => {
  capture = async () => { throw new CaptureError('navigation_timeout', 504); };
  let r = await post(body());
  assert.equal(r.status, 504);
  assert.equal((await r.json()).error, 'navigation_timeout');
  capture = async () => { throw new Error('secret internals /app/src/capture.js'); };
  r = await post(body());
  assert.equal(r.status, 500);
  const text = JSON.stringify(await r.json());
  assert.ok(!text.includes('secret') && !text.includes('/app'));
});

test('limits concurrency and answers 429 busy when the queue wait expires', async () => {
  capture = () => new Promise((resolve) => { release = () => resolve({ screenshots: { desktop: { mime: 'image/png', width: 1, height: 1, data: 'AAAA' } }, errors: {}, blocked: 0 }); });
  const first = post(body());
  await new Promise((r) => setTimeout(r, 30));
  const second = await post(body({ request_id: 'req_87654321' }));
  assert.equal(second.status, 429);
  assert.equal((await second.json()).error, 'busy');
  release();
  assert.equal((await first).status, 200);
});

test('createLimiter hands slots over in order and frees them', async () => {
  const l = createLimiter(1, 200);
  const r1 = await l.acquire();
  const p2 = l.acquire();
  assert.equal(l.active, 1);
  r1();
  const r2 = await p2;
  assert.equal(typeof r2, 'function');
  r2();
  assert.equal(l.active, 0);
});

test('POST /render returns the rendered HTML for one viewport and keeps the same gates', async () => {
  const render = (b, headers = {}) => fetch(`${base}/render`, { method: 'POST', headers: { 'content-type': 'application/json', 'x-screenshot-token': TOKEN, ...headers }, body: b });
  let seen;
  capture = async (a) => { seen = a; return { screenshots: { desktop: { html: '<html><h1>Hi</h1></html>', final_url: 'https://example.com/' } }, errors: {}, blocked: 0 }; };

  const ok = await render(body({ viewport: 'desktop' }));
  assert.equal(ok.status, 200);
  assert.deepEqual(await ok.json(), { request_id: 'req_12345678', html: '<html><h1>Hi</h1></html>', final_url: 'https://example.com/' });
  assert.equal(seen.output, 'html');

  capture = async () => { throw new Error('must not be called'); };
  assert.equal((await render(body({ viewport: 'both' }))).status, 400);
  assert.equal((await render(body({ viewport: 'desktop' }), { 'x-screenshot-token': 'wrong' })).status, 401);
  assert.equal((await render(body({ viewport: 'desktop', url: 'https://private.test/' }))).status, 422);
});
