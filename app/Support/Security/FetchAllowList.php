<?php

namespace App\Support\Security;

/**
 * Testing-only exception to the "public addresses only" rule, for the Playwright e2e stack whose fixture site lives on
 * the private compose network. A host is permitted ONLY when ALL of these hold:
 *   1. the app environment is "local" or "testing" (never production/staging: the list is ignored there),
 *   2. the host is in config('security.fetch_allow_hosts') (set from E2E_ALLOW_HOSTS),
 *   3. it matches exactly (no wildcards, no suffix matching).
 * Only the private-address check is skipped for such a host; normalization, DNS pinning, redirect checks (each hop is
 * checked again), size and time caps all still apply.
 */
final class FetchAllowList
{
    public static function permits(string $host): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        return in_array(strtolower($host), (array) config('security.fetch_allow_hosts', []), true);
    }
}
