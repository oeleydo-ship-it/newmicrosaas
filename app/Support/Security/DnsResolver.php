<?php

namespace App\Support\Security;

interface DnsResolver
{
    /**
     * All A and AAAA addresses for $host as textual IPs, in answer order. Empty array if none / lookup failed.
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}
