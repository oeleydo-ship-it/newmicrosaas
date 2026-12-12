// The SSRF gate applied to EVERY request the browser makes (navigation, redirect hops, subresources) and to the URL
// the API receives. Fail closed: anything not positively recognised as a public http(s) target on port 80/443 is blocked.

import dns from 'node:dns';
import net from 'node:net';
import { isBlockedIp } from './ipBlocklist.js';

const NETWORK_SCHEMES = new Set(['http:', 'https:']);
// Resources created by the page itself. They carry no network destination (blob:/data:) so there is nothing to resolve.
const INTERNAL_SCHEMES = new Set(['data:', 'blob:', 'about:']);
const ALLOWED_PORTS = new Set(['', '80', '443']);

const defaultLookup = (host) => dns.promises.lookup(host, { all: true, verbatim: true });

/**
 * @param {object} [opts]
 * @param {(host: string) => Promise<Array<{address: string}>>} [opts.lookup] injectable for tests
 * @param {number} [opts.dnsTimeoutMs]
 */
export function createGuard({ lookup = defaultLookup, dnsTimeoutMs = 3000 } = {}) {
  /** @type {Map<string, Promise<{ok: boolean, reason?: string}>>} per-guard (= per request) DNS verdict cache */
  const hostVerdicts = new Map();

  async function checkHost(host) {
    if (net.isIP(host)) {
      return isBlockedIp(host) ? { ok: false, reason: 'private_ip' } : { ok: true };
    }
    let timer;
    try {
      const answers = await Promise.race([
        lookup(host),
        new Promise((_, reject) => {
          timer = setTimeout(() => reject(new Error('dns_timeout')), dnsTimeoutMs);
        }),
      ]);
      const list = Array.isArray(answers) ? answers : [];
      if (list.length === 0) return { ok: false, reason: 'dns_failed' };
      // EVERY answer must be public: a mixed answer set is how rebinding / dual-homing tricks are staged.
      for (const a of list) if (isBlockedIp(a.address)) return { ok: false, reason: 'private_ip' };
      return { ok: true };
    } catch {
      return { ok: false, reason: 'dns_failed' };
    } finally {
      clearTimeout(timer);
    }
  }

  /**
   * @param {string} rawUrl
   * @param {{navigation?: boolean}} [opts] navigation=true: only http(s) is acceptable (no data:/blob: documents)
   * @returns {Promise<{ok: boolean, reason?: string}>}
   */
  async function check(rawUrl, { navigation = false } = {}) {
    let url;
    try {
      url = new URL(rawUrl); // WHATWG parsing canonicalises 2130706433, 0x7f.1, 127.1 ... into dotted quads
    } catch {
      return { ok: false, reason: 'invalid_url' };
    }
    if (!navigation && INTERNAL_SCHEMES.has(url.protocol)) return { ok: true };
    if (!NETWORK_SCHEMES.has(url.protocol)) return { ok: false, reason: 'bad_scheme' };
    if (url.username !== '' || url.password !== '') return { ok: false, reason: 'userinfo' };
    if (!ALLOWED_PORTS.has(url.port)) return { ok: false, reason: 'bad_port' };

    // URL.hostname keeps brackets around IPv6 literals.
    const host = url.hostname.replace(/^\[|\]$/g, '').toLowerCase().replace(/\.$/, '');
    if (host === '') return { ok: false, reason: 'invalid_url' };
    if (!hostVerdicts.has(host)) hostVerdicts.set(host, checkHost(host));
    return hostVerdicts.get(host);
  }

  return { check };
}

/** request.frame() throws when the frame is already gone (popup/context closing): then treat any navigation as main-frame (stricter). */
export function isMainFrameNavigation(request) {
  try {
    return request.isNavigationRequest() && request.frame()?.parentFrame() == null;
  } catch {
    return true;
  }
}

/**
 * Playwright route handler: block anything the guard refuses, otherwise let it continue (to the egress proxy).
 * `state.blocked` collects what was refused so the API can report blocked_url for the main frame.
 *
 * @param {{check: Function}} guard
 * @param {{blocked: Array<{url: string, reason: string, navigation: boolean}>, log?: Function}} state
 */
export function createRouteHandler(guard, state) {
  return async (route) => {
    const request = route.request();
    const url = request.url();
    const navigation = isMainFrameNavigation(request);
    let verdict;
    try {
      verdict = await guard.check(url, { navigation });
    } catch {
      verdict = { ok: false, reason: 'guard_error' };
    }
    if (!verdict.ok) {
      state.blocked.push({ url, reason: verdict.reason, navigation });
      await route.abort('blockedbyclient').catch(() => {});
      return;
    }
    await route.continue().catch(() => {});
  };
}
