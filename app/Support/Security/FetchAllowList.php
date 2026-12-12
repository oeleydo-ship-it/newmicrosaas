<?php

namespace App\Support\Security;

/**
 * Testing-only exception to the "public addresses only" rule, for the Playwright e2e stack whose fixture site lives on
 * the private compose network. A host is permitted ONLY when ALL of these hold:
 *   1. the app environment is "local" or "testing" AND app.debug is on (never production/staging: the list is ignored there),
 *   2. the host is in config('security.fetch_allow_hosts') (set from E2E_ALLOW_HOSTS),
 *   3. it matches exactly (no wildcards, no suffix matching).
 * The host may then resolve ONLY to RFC1918 / unique-local addresses (IpGuard::isPrivateLan): never loopback, link-local,
 * metadata, CGNAT, 0/8, multicast or reserved. Only the public-address check is relaxed for such a host; normalization, DNS pinning, redirect checks (each hop is
 * checked again), size and time caps all still apply.
 */
final class FetchAllowList
{
    /** The list only exists in local/testing AND with APP_DEBUG on; anywhere else it is ignored. */
    public static function active(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('app.debug');
    }

    public static function permits(string $host): bool
    {
        if (! self::active()) {
            return false;
        }

        return in_array(strtolower($host), (array) config('security.fetch_allow_hosts', []), true);
    }
}
