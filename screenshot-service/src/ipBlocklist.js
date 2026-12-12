// Decides whether an IP address is a globally routable unicast address we are willing to connect to.
// Mirrors app/Support/Security/IpGuard.php (the PHP side of the same policy). Deny by default:
//  - IPv4: everything except addresses outside the special-purpose ranges listed below.
//  - IPv6: ONLY 2000::/3 (global unicast) is eligible, minus the special ranges below. Everything else
//    (::, ::1, ::/96 IPv4-compatible, fc00::/7 incl. fd00::/8, fe80::/10, ff00::/8, 64:ff9b::/96 NAT64, 100::/64 ...)
//    is refused simply by not being in 2000::/3.
//  - IPv4-mapped IPv6 (::ffff:a.b.c.d / ::ffff:xxxx:xxxx) and 6to4 (2002::/16) are judged by the embedded IPv4 address.
//  - Anything that is not a plain textual IPv4/IPv6 address is "blocked" (fail closed).

import net from 'node:net';

const BLOCKED_V4 = [
  '0.0.0.0/8', // "this network"
  '10.0.0.0/8', // RFC1918
  '100.64.0.0/10', // CGNAT (also Alibaba metadata 100.100.100.200)
  '127.0.0.0/8', // loopback
  '169.254.0.0/16', // link-local (cloud metadata 169.254.169.254)
  '172.16.0.0/12', // RFC1918
  '192.0.0.0/24', // IETF protocol assignments
  '192.0.2.0/24', // TEST-NET-1
  '192.88.99.0/24', // 6to4 relay anycast
  '192.168.0.0/16', // RFC1918
  '198.18.0.0/15', // benchmarking
  '198.51.100.0/24', // TEST-NET-2
  '203.0.113.0/24', // TEST-NET-3
  '224.0.0.0/4', // multicast
  '240.0.0.0/4', // reserved + broadcast
];

// Ranges inside 2000::/3 that are not globally reachable unicast.
const BLOCKED_V6_IN_GLOBAL = ['2001::/23', '2001:db8::/32', '3fff::/20'];

const METADATA = ['169.254.169.254', 'fd00:ec2::254', '100.100.100.200'];

/** @param {string} s dotted quad @returns {number|null} */
export function parseIPv4(s) {
  if (!/^\d{1,3}(\.\d{1,3}){3}$/.test(s)) return null;
  const parts = s.split('.').map(Number);
  if (parts.some((p) => p > 255)) return null;
  return ((parts[0] << 24) | (parts[1] << 16) | (parts[2] << 8) | parts[3]) >>> 0;
}

/** @param {string} s @returns {bigint|null} 128-bit value */
export function parseIPv6(s) {
  if (!net.isIPv6(s) || s.includes('%')) return null;
  let head = s;
  let tail4 = null;
  const lastColon = s.lastIndexOf(':');
  if (s.includes('.')) {
    tail4 = parseIPv4(s.slice(lastColon + 1));
    if (tail4 === null) return null;
    head = s.slice(0, lastColon + 1) + '0:0';
  }
  const dbl = head.split('::');
  if (dbl.length > 2) return null;
  const left = dbl[0] === '' ? [] : dbl[0].split(':');
  const right = dbl.length === 2 ? (dbl[1] === '' ? [] : dbl[1].split(':')) : [];
  let groups;
  if (dbl.length === 2) {
    const fill = 8 - left.length - right.length;
    if (fill < 1) return null;
    groups = [...left, ...Array(fill).fill('0'), ...right];
  } else {
    groups = left;
  }
  if (groups.length !== 8) return null;
  let v = 0n;
  for (const g of groups) {
    if (!/^[0-9a-fA-F]{1,4}$/.test(g)) return null;
    v = (v << 16n) | BigInt(parseInt(g, 16));
  }
  if (tail4 !== null) v = (v & ~0xffffffffn) | BigInt(tail4);
  return v;
}

const v4Ranges = BLOCKED_V4.map(cidr4);
function cidr4(c) {
  const [base, bits] = c.split('/');
  const b = Number(bits);
  const mask = b === 0 ? 0 : (0xffffffff << (32 - b)) >>> 0;
  return { net: (parseIPv4(base) & mask) >>> 0, mask };
}

function blockedV4(n) {
  for (const r of v4Ranges) if (((n & r.mask) >>> 0) === r.net) return true;
  return false;
}

function cidr6(c) {
  const [base, bits] = c.split('/');
  const b = BigInt(bits);
  const mask = b === 0n ? 0n : ((1n << 128n) - 1n) ^ ((1n << (128n - b)) - 1n);
  return { net: parseIPv6(base) & mask, mask };
}
const v6Blocked = BLOCKED_V6_IN_GLOBAL.map(cidr6);
const GLOBAL_UNICAST = cidr6('2000::/3');
const SIX_TO_FOUR = cidr6('2002::/16');
const V4_MAPPED = cidr6('::ffff:0:0/96');
const inV6 = (v, r) => (v & r.mask) === r.net;

/**
 * @param {string} ip textual address (brackets / zone ids / CIDR / hostnames are refused)
 * @returns {boolean} true when the address must NOT be connected to
 */
export function isBlockedIp(ip) {
  if (typeof ip !== 'string' || ip === '') return true;
  if (METADATA.includes(ip.toLowerCase())) return true;
  if (net.isIPv4(ip)) {
    const n = parseIPv4(ip);
    return n === null || blockedV4(n);
  }
  if (net.isIPv6(ip)) {
    const v = parseIPv6(ip);
    if (v === null) return true;
    if (inV6(v, V4_MAPPED)) return blockedV4(Number(v & 0xffffffffn));
    if (inV6(v, SIX_TO_FOUR)) return blockedV4(Number((v >> 80n) & 0xffffffffn));
    if (!inV6(v, GLOBAL_UNICAST)) return true;
    return v6Blocked.some((r) => inV6(v, r));
  }
  return true;
}
