import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isBlockedIp } from '../src/ipBlocklist.js';

const blocked = [
  // IPv4 special purpose
  '0.0.0.0', '0.1.2.3', '10.0.0.1', '10.255.255.255', '100.64.0.1', '100.127.255.255', '100.100.100.200',
  '127.0.0.1', '127.255.255.254', '169.254.169.254', '169.254.0.1', '172.16.0.1', '172.31.255.255',
  '192.0.0.1', '192.0.2.1', '192.88.99.1', '192.168.0.1', '192.168.255.255', '198.18.0.1', '198.19.255.255',
  '198.51.100.7', '203.0.113.9', '224.0.0.1', '239.255.255.255', '240.0.0.1', '255.255.255.255',
  // IPv6
  '::', '::1', 'fd00::1', 'fd12:3456::1', 'fc00::1', 'fe80::1', 'ff02::1', 'fd00:ec2::254',
  '64:ff9b::7f00:1', '100::1', '::127.0.0.1', '2001::1', '2001:db8::1', '3fff::1',
  // IPv4-mapped and 6to4 wrap a private v4
  '::ffff:127.0.0.1', '::ffff:169.254.169.254', '::ffff:10.0.0.1', '::ffff:7f00:1', '::ffff:a9fe:a9fe', '::ffff:c0a8:1',
  '2002:7f00:1::1', '2002:0a00:0001::1', '2002:c0a8:0001::',
  // not plain addresses: fail closed
  '', 'localhost', 'example.com', '127.1', '0x7f.0.0.1', '2130706433', '[::1]', '::1%lo0', '10.0.0.1/8', '1.2.3.4.5', '256.1.1.1', ' 8.8.8.8',
];

const allowed = [
  '8.8.8.8', '1.1.1.1', '93.184.216.34', '172.15.255.255', '172.32.0.1', '100.63.255.255', '100.128.0.1',
  '192.0.3.1', '192.169.0.1', '198.20.0.1', '223.255.255.255',
  '2606:4700:4700::1111', '2a00:1450:4001::200e', '2001:4860:4860::8888',
  '::ffff:8.8.8.8', '::ffff:808:808', '2002:0808:0808::1',
];

for (const ip of blocked) {
  test(`blocks ${JSON.stringify(ip)}`, () => assert.equal(isBlockedIp(ip), true));
}
for (const ip of allowed) {
  test(`allows public ${ip}`, () => assert.equal(isBlockedIp(ip), false));
}

test('non-strings are blocked', () => {
  for (const v of [null, undefined, 42, {}, []]) assert.equal(isBlockedIp(v), true);
});
