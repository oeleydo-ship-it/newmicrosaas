// Tiny HTTP API: POST /capture and POST /render {url, viewport, request_id} + GET /health. Internal-only: authenticated with a shared
// secret, accepts ONLY those three fields, never writes to disk, holds no storage credentials.

import http from 'node:http';
import crypto from 'node:crypto';
import { pathToFileURL } from 'node:url';
import { loadConfig } from './config.js';
import { createGuard } from './guard.js';
import { capture as realCapture, CaptureError, closeBrowser } from './capture.js';

const ALLOWED_KEYS = ['url', 'viewport', 'request_id'];
const VIEWPORT_VALUES = ['desktop', 'mobile', 'both'];

export function log(level, msg, extra = {}) {
  process.stdout.write(`${JSON.stringify({ ts: new Date().toISOString(), level, msg, ...extra })}\n`);
}

/** Constant-time comparison that does not leak the length either (both sides are hashed first). */
export function tokenMatches(provided, expected) {
  if (!expected || typeof provided !== 'string') return false;
  const a = crypto.createHash('sha256').update(provided).digest();
  const b = crypto.createHash('sha256').update(expected).digest();
  return crypto.timingSafeEqual(a, b);
}

/** Counting semaphore with a bounded wait. */
export function createLimiter(max, waitMs) {
  let active = 0;
  const waiters = [];
  const release = () => {
    const next = waiters.shift();
    if (next) {
      clearTimeout(next.timer);
      next.resolve(true); // slot handed over; `active` stays the same
    } else {
      active -= 1;
    }
  };
  return {
    get active() {
      return active;
    },
    async acquire() {
      if (active < max) {
        active += 1;
        return release;
      }
      const ok = await new Promise((resolve) => {
        const w = { resolve };
        w.timer = setTimeout(() => {
          const i = waiters.indexOf(w);
          if (i >= 0) waiters.splice(i, 1);
          resolve(false);
        }, waitMs);
        waiters.push(w);
      });
      return ok ? release : null;
    },
  };
}

function send(res, status, body) {
  const payload = JSON.stringify(body);
  res.writeHead(status, { 'content-type': 'application/json', 'content-length': Buffer.byteLength(payload), 'cache-control': 'no-store', 'x-content-type-options': 'nosniff' });
  res.end(payload);
}

function readBody(req, max) {
  return new Promise((resolve, reject) => {
    let size = 0;
    let over = false;
    const chunks = [];
    req.on('data', (c) => {
      if (over) return; // keep draining (discarding) so the 413 can be delivered; the socket is closed after the reply
      size += c.length;
      if (size > max) {
        over = true;
        chunks.length = 0;
        reject(new CaptureError('payload_too_large', 413));
        return;
      }
      chunks.push(c);
    });
    req.on('end', () => resolve(Buffer.concat(chunks).toString('utf8')));
    req.on('error', reject);
  });
}

/** @returns {{ok: true, value: {url: string, viewport: string, request_id: string}} | {ok: false, error: string}} */
export function validatePayload(raw) {
  if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) return { ok: false, error: 'bad_request' };
  const keys = Object.keys(raw);
  if (keys.length !== ALLOWED_KEYS.length || !ALLOWED_KEYS.every((k) => keys.includes(k))) return { ok: false, error: 'bad_request' };
  const { url, viewport, request_id: requestId } = raw;
  if (typeof url !== 'string' || url.length === 0 || url.length > 2048) return { ok: false, error: 'bad_request' };
  if (!VIEWPORT_VALUES.includes(viewport)) return { ok: false, error: 'bad_request' };
  if (typeof requestId !== 'string' || !/^[A-Za-z0-9_-]{8,64}$/.test(requestId)) return { ok: false, error: 'bad_request' };
  let parsed;
  try {
    parsed = new URL(url);
  } catch {
    return { ok: false, error: 'bad_request' };
  }
  if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return { ok: false, error: 'blocked_url' };
  return { ok: true, value: { url, viewport, request_id: requestId } };
}

/**
 * @param {object} config
 * @param {object} [deps] injectable for tests: capture, guardFactory
 */
export function createServer(config, deps = {}) {
  const capture = deps.capture ?? realCapture;
  const guardFactory = deps.guardFactory ?? (() => createGuard());
  const limiter = createLimiter(config.maxConcurrency, config.queueWaitMs);

  return http.createServer(async (req, res) => {
    try {
      const path = (req.url ?? '').split('?')[0];
      if (req.method === 'GET' && path === '/health') {
        return send(res, 200, { status: 'ok', active: limiter.active });
      }
      const output = path === '/render' ? 'html' : 'screenshot';
      if (req.method !== 'POST' || (path !== '/capture' && path !== '/render')) return send(res, 404, { error: 'not_found' });

      if (!tokenMatches(req.headers['x-screenshot-token'], config.token)) {
        log('warn', 'unauthorized request');
        return send(res, 401, { error: 'unauthorized' });
      }
      if (!String(req.headers['content-type'] ?? '').toLowerCase().startsWith('application/json')) {
        return send(res, 415, { error: 'bad_request' });
      }
      let payload;
      try {
        payload = JSON.parse(await readBody(req, config.maxRequestBodyBytes));
      } catch (e) {
        if (e instanceof CaptureError) {
          res.setHeader('connection', 'close');
          res.on('finish', () => req.destroy());
          return send(res, e.status, { error: e.code });
        }
        return send(res, 400, { error: 'bad_request' });
      }
      const v = validatePayload(payload);
      if (!v.ok) return send(res, v.error === 'blocked_url' ? 422 : 400, { error: v.error });
      const { url, viewport, request_id: requestId } = v.value;
      if (output === 'html' && viewport === 'both') return send(res, 400, { error: 'bad_request' }); // one DOM per call

      // First gate: the API refuses a private target before any browser work. (Every browser request is gated again.)
      const guard = guardFactory();
      const verdict = await guard.check(url, { navigation: true });
      const host = new URL(url).hostname;
      if (!verdict.ok) {
        log('warn', 'blocked url', { request_id: requestId, host, reason: verdict.reason });
        return send(res, 422, { error: 'blocked_url' });
      }

      const abort = new AbortController();
      res.on('close', () => {
        if (!res.writableFinished) abort.abort(); // client hung up: stop the browser work
      });
      const release = await limiter.acquire();
      if (release === null) return send(res, 429, { error: 'busy' });
      const started = Date.now();
      try {
        const out = await capture({ url, viewport, config, log: (m, x) => log('info', m, { request_id: requestId, ...x }), guard, signal: abort.signal, output });
        log('info', 'captured', { request_id: requestId, host, viewport, ms: Date.now() - started, blocked_requests: out.blocked, errors: out.errors });
        if (output === 'html') {
          return send(res, 200, { request_id: requestId, html: out.screenshots[viewport].html, final_url: out.screenshots[viewport].final_url });
        }
        return send(res, 200, { request_id: requestId, screenshots: out.screenshots, errors: out.errors });
      } catch (e) {
        const code = e instanceof CaptureError ? e.code : 'internal_error';
        const status = e instanceof CaptureError ? e.status : 500;
        log('warn', 'capture failed', { request_id: requestId, host, code, ms: Date.now() - started, ...(e instanceof CaptureError ? {} : { err: String(e?.message ?? e).slice(0, 300) }) });
        return send(res, status, { error: code, request_id: requestId });
      } finally {
        release();
      }
    } catch (e) {
      log('error', 'unhandled', { err: String(e?.message ?? e) });
      if (!res.headersSent) send(res, 500, { error: 'internal_error' });
    }
  });
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const config = loadConfig();
  if (!config.token || config.token.length < 16) {
    log('error', 'SCREENSHOT_SERVICE_TOKEN must be set (16+ chars); refusing to start');
    process.exit(1);
  }
  if (!config.proxy && process.env.ALLOW_DIRECT_EGRESS !== 'true') {
    // The egress proxy is the hard stop for redirect hops and DNS rebinding; never run without it by accident.
    log('error', 'EGRESS_PROXY_URL must be set (set ALLOW_DIRECT_EGRESS=true only for local experiments); refusing to start');
    process.exit(1);
  }
  const server = createServer(config);
  server.requestTimeout = 10_000;
  server.headersTimeout = 5_000;
  server.listen(config.port, config.host, () =>
    log('info', 'listening', { port: config.port, proxy: Boolean(config.proxy), sandbox: config.sandbox, concurrency: config.maxConcurrency }),
  );
  const shutdown = () => {
    server.close();
    closeBrowser().finally(() => process.exit(0));
  };
  process.on('SIGTERM', shutdown);
  process.on('SIGINT', shutdown);
}
