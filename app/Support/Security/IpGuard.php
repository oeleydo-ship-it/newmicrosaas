<?php

namespace App\Support\Security;

/**
 * Decides whether an IP address is a globally routable unicast address we are willing to connect to.
 *
 * Deny by default:
 *  - IPv4: everything except addresses outside the special-purpose registry ranges listed below.
 *  - IPv6: ONLY 2000::/3 (global unicast) is eligible; within it the special ranges below are removed.
 *    Everything else (::/128, ::1, ::/96 IPv4-compatible, fc00::/7, fe80::/10, ff00::/8, NAT64 64:ff9b::/96 and
 *    64:ff9b:1::/48, 100::/64, ...) is refused simply by not being in 2000::/3.
 *  - IPv4-mapped IPv6 (::ffff:a.b.c.d) is judged by the embedded IPv4 address; 6to4 (2002::/16) likewise by the
 *    embedded IPv4 address; Teredo (2001::/32, inside 2001::/23) is refused outright.
 *  - Anything that is not a plain textual IPv4/IPv6 address (hostnames, 127.1, 0x7f.0.0.1, 2130706433, [::1], zone ids,
 *    CIDR, whitespace) is "not public": false.
 */
final class IpGuard
{
    /** IPv4 special-purpose / non-global ranges (IANA registry + RFC 6890 + cloud metadata). */
    private const BLOCKED_V4 = [
        '0.0.0.0/8',        // "this network"
        '10.0.0.0/8',       // RFC1918
        '100.64.0.0/10',    // CGNAT (also Alibaba metadata 100.100.100.200)
        '127.0.0.0/8',      // loopback
        '169.254.0.0/16',   // link-local (AWS/GCP/Azure metadata 169.254.169.254)
        '172.16.0.0/12',    // RFC1918
        '192.0.0.0/24',     // IETF protocol assignments
        '192.0.2.0/24',     // TEST-NET-1
        '192.88.99.0/24',   // 6to4 relay anycast (deprecated)
        '192.168.0.0/16',   // RFC1918
        '198.18.0.0/15',    // benchmarking
        '198.51.100.0/24',  // TEST-NET-2
        '203.0.113.0/24',   // TEST-NET-3
        '224.0.0.0/4',      // multicast
        '240.0.0.0/4',      // reserved + 255.255.255.255 broadcast
    ];

    /** Ranges inside 2000::/3 that are not globally reachable unicast. */
    private const BLOCKED_V6_IN_GLOBAL = [
        '2001::/23',      // IETF protocol assignments: Teredo 2001::/32, benchmarking 2001:2::/48, ORCHID 2001:10::/28, ...
        '2001:db8::/32',  // documentation
        '3fff::/20',      // documentation (RFC 9637)
    ];

    /** Cloud metadata endpoints, listed explicitly even though the ranges above already cover them. */
    private const METADATA = ['169.254.169.254', 'fd00:ec2::254', '100.100.100.200'];

    public function isPublic(string $ip): bool
    {
        if (! preg_match('/^[0-9a-fA-F:.]+$/D', $ip)) {
            return false;
        }
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach (self::METADATA as $m) {
            if (inet_pton($m) === $bin) {
                return false;
            }
        }

        return strlen($bin) === 4 ? $this->publicV4($bin) : $this->publicV6($bin);
    }

    /**
     * Narrow check for the testing-only allow-list (FetchAllowList): true ONLY for RFC1918 IPv4 (10/8, 172.16/12,
     * 192.168/16) and IPv6 unique-local (fc00::/7) addresses. Loopback, link-local, metadata, CGNAT, 0/8, multicast,
     * reserved, IPv4-mapped IPv6 and anything unparsable are false.
     */
    public function isPrivateLan(string $ip): bool
    {
        if (! preg_match('/^[0-9a-fA-F:.]+$/D', $ip) || ($bin = @inet_pton($ip)) === false) {
            return false;
        }
        foreach (self::METADATA as $m) {
            if (inet_pton($m) === $bin) {
                return false;
            }
        }
        if (strlen($bin) === 4) {
            return $this->inCidr($bin, '10.0.0.0/8') || $this->inCidr($bin, '172.16.0.0/12') || $this->inCidr($bin, '192.168.0.0/16');
        }

        return (ord($bin[0]) & 0xFE) === 0xFC; // fc00::/7; fd00:ec2::254 is excluded above
    }

    private function publicV4(string $bin): bool
    {
        foreach (self::BLOCKED_V4 as $cidr) {
            if ($this->inCidr($bin, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private function publicV6(string $bin): bool
    {
        // IPv4-mapped ::ffff:0:0/96 -> judge the embedded IPv4.
        if (substr($bin, 0, 10) === str_repeat("\0", 10) && substr($bin, 10, 2) === "\xff\xff") {
            return $this->publicV4(substr($bin, 12, 4));
        }
        // Deny by default: only global unicast 2000::/3 is eligible.
        if ((ord($bin[0]) & 0xE0) !== 0x20) {
            return false;
        }
        // 6to4 2002::/16 embeds the IPv4 address in bits 16..47.
        if ($bin[0] === "\x20" && $bin[1] === "\x02") {
            return $this->publicV4(substr($bin, 2, 4));
        }
        foreach (self::BLOCKED_V6_IN_GLOBAL as $cidr) {
            if ($this->inCidr($bin, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private function inCidr(string $bin, string $cidr): bool
    {
        [$base, $bits] = explode('/', $cidr);
        $baseBin = inet_pton($base);
        $bits = (int) $bits;
        $fullBytes = intdiv($bits, 8);
        if ($fullBytes > 0 && strncmp($bin, $baseBin, $fullBytes) !== 0) {
            return false;
        }
        $rem = $bits % 8;
        if ($rem === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rem)) & 0xFF;

        return (ord($bin[$fullBytes]) & $mask) === (ord($baseBin[$fullBytes]) & $mask);
    }
}
