import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createGuard, createRouteHandler } from '../src/guard.js';

const dnsMap = (zones) => async (host) => {
  const answers = zones[host];
  if (!answers) throw Object.assign(new Error('ENOTFOUND'), { code: 'ENOTFOUND' });
  return answers.map((address) => ({ address, family: address.includes(':') ? 6 : 4 }));
};

const guardFor = (zones = {}) => createGuard({ lookup: dnsMap(zones), dnsTimeoutMs: 200 });

test('allows a public hostname on default ports', async () => {
  const g = guardFor({ 'example.com': ['93.184.216.34'] });
  assert.deepEqual(await g.check('https://example.com/a?b=c'), { ok: true });
  assert.deepEqual(await g.check('http://example.com:80/'), { ok: true });
  assert.deepEqual(await g.check('https://example.com:443/'), { ok: true });
});

test('blocks metadata and private IP literals, in every spelling the URL parser canonicalises', async () => {
  const g = guardFor();
  for (const u of [
    'http://169.254.169.254/latest/meta-data/', 'http://127.0.0.1/', 'http://[::1]/', 'http://10.0.0.1/',
    'http://2130706433/', 'http://0x7f.1/', 'http://127.1/', 'http://[::ffff:169.254.169.254]/', 'http://[fd00::1]/',
    'http://0.0.0.0/', 'http://100.64.0.1/', 'http://[fd00:ec2::254]/', 'https://192.168.1.1/', 'http://0177.0.0.1/',
  ]) {
    const v = await g.check(u);
    assert.equal(v.ok, false, u);
    assert.equal(v.reason, 'private_ip', u);
  }
});

test('blocks a hostname that resolves to a private address (mock DNS -> 10.0.0.1)', async () => {
  const g = guardFor({ 'evil.example': ['10.0.0.1'] });
  assert.deepEqual(await g.check('https://evil.example/'), { ok: false, reason: 'private_ip' });
});

test('blocks when ANY answer is private (dual-homed / mixed answers)', async () => {
  const g = guardFor({ 'mixed.example': ['93.184.216.34', '169.254.169.254'], 'v6.example': ['2606:4700::1', 'fd00::5'] });
  assert.equal((await g.check('https://mixed.example/')).ok, false);
  assert.equal((await g.check('https://v6.example/')).ok, false);
});

test('blocks localhost names via DNS, and unresolvable hosts fail closed', async () => {
  const g = guardFor({ localhost: ['127.0.0.1', '::1'] });
  assert.equal((await g.check('http://localhost/')).reason, 'private_ip');
  assert.equal((await g.check('http://nxdomain.example/')).reason, 'dns_failed');
});

test('DNS timeouts fail closed', async () => {
  const g = createGuard({ lookup: () => new Promise(() => {}), dnsTimeoutMs: 30 });
  assert.equal((await g.check('https://slow.example/')).reason, 'dns_failed');
});

test('rejects non http(s) schemes, userinfo and ports other than 80/443', async () => {
  const g = guardFor({ 'example.com': ['93.184.216.34'] });
  assert.equal((await g.check('file:///etc/passwd')).reason, 'bad_scheme');
  assert.equal((await g.check('ftp://example.com/')).reason, 'bad_scheme');
  assert.equal((await g.check('ws://example.com/')).reason, 'bad_scheme');
  assert.equal((await g.check('chrome://settings')).reason, 'bad_scheme');
  assert.equal((await g.check('javascript:alert(1)')).reason, 'bad_scheme');
  assert.equal((await g.check('https://user:pw@example.com/')).reason, 'userinfo');
  assert.equal((await g.check('https://user@example.com/')).reason, 'userinfo');
  for (const p of [22, 25, 3306, 5432, 6379, 8080, 8443, 9000]) {
    assert.equal((await g.check(`http://example.com:${p}/`)).reason, 'bad_port', String(p));
  }
  assert.equal((await g.check('not a url')).reason, 'invalid_url');
});

test('data: and blob: are fine for page-internal resources but never as a navigation target', async () => {
  const g = guardFor();
  assert.deepEqual(await g.check('data:image/png;base64,AAAA'), { ok: true });
  assert.deepEqual(await g.check('blob:https://example.com/uuid'), { ok: true });
  assert.equal((await g.check('data:text/html,<script>1</script>', { navigation: true })).reason, 'bad_scheme');
});

test('resolves each host once per guard (verdict cache) so subresource floods do not hammer DNS', async () => {
  let calls = 0;
  const g = createGuard({ lookup: async () => { calls += 1; return [{ address: '93.184.216.34' }]; } });
  await Promise.all([1, 2, 3, 4, 5].map((i) => g.check(`https://cdn.example/${i}.js`)));
  assert.equal(calls, 1);
});

// ---- route handler -------------------------------------------------------------------------------------------

function fakeRoute(url, { navigation = false } = {}) {
  const calls = { aborted: null, continued: false };
  return {
    calls,
    request: () => ({ url: () => url, isNavigationRequest: () => navigation, frame: () => ({ parentFrame: () => null }) }),
    abort: async (reason) => { calls.aborted = reason; },
    continue: async () => { calls.continued = true; },
  };
}

test('route handler aborts a request to 169.254.169.254 and never continues it', async () => {
  const state = { blocked: [] };
  const handler = createRouteHandler(guardFor(), state);
  const route = fakeRoute('http://169.254.169.254/latest/meta-data/iam/security-credentials/');
  await handler(route);
  assert.equal(route.calls.aborted, 'blockedbyclient');
  assert.equal(route.calls.continued, false);
  assert.equal(state.blocked[0].reason, 'private_ip');
});

test('route handler aborts a subresource whose hostname resolves to 10.0.0.1 (mock DNS)', async () => {
  const state = { blocked: [] };
  const handler = createRouteHandler(guardFor({ 'rebind.example': ['10.0.0.1'] }), state);
  const route = fakeRoute('https://rebind.example/pixel.png');
  await handler(route);
  assert.equal(route.calls.aborted, 'blockedbyclient');
  assert.equal(route.calls.continued, false);
});

test('route handler also guards redirect hops: the same handler sees each hop and blocks the private one', async () => {
  const state = { blocked: [] };
  const handler = createRouteHandler(guardFor({ 'public.example': ['93.184.216.34'] }), state);
  const hop1 = fakeRoute('https://public.example/redirect', { navigation: true });
  const hop2 = fakeRoute('http://192.168.0.10/admin', { navigation: true });
  await handler(hop1);
  await handler(hop2);
  assert.equal(hop1.calls.continued, true);
  assert.equal(hop2.calls.aborted, 'blockedbyclient');
  assert.deepEqual(state.blocked.map((b) => [b.reason, b.navigation]), [['private_ip', true]]);
});

test('route handler lets public requests through, and fails closed if the guard throws', async () => {
  const ok = fakeRoute('https://example.com/app.js');
  await createRouteHandler(guardFor({ 'example.com': ['93.184.216.34'] }), { blocked: [] })(ok);
  assert.equal(ok.calls.continued, true);

  const boom = fakeRoute('https://example.com/app.js');
  const state = { blocked: [] };
  await createRouteHandler({ check: async () => { throw new Error('boom'); } }, state)(boom);
  assert.equal(boom.calls.aborted, 'blockedbyclient');
  assert.equal(state.blocked[0].reason, 'guard_error');
});
