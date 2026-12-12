<?php

namespace App\Support\Security;

interface DnsResolver
{
    /**
     * All A and AAAA addresses for $host as textual IPs, in answer order. Empty array if none / lookup failed.
     * Implementations MUST give up within $timeout seconds and throw FetchFailedException(reason 'timeout').
     *
     * @return list<string>
     *
     * @throws FetchFailedException
     */
    public function resolve(string $host, float $timeout = 2.0): array;
}
