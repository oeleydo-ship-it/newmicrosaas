<?php

namespace Tests\Support\Ssrf;

use App\Support\Security\DnsResolver;

/** Scripted DNS: each host maps to a list of answers; successive lookups consume successive answers (last one repeats). */
class FakeDnsResolver implements DnsResolver
{
    /** @var array<string, int> */
    public array $calls = [];

    /** @var list<float> timeout argument received on each lookup */
    public array $timeouts = [];

    /**
     * @param  array<string, list<list<string>>|list<string>>  $zones  host => answer, or host => list of answers per lookup
     * @param  (callable(string, float): void)|null  $onResolve  hook run on every lookup (tests burn fake-clock time here)
     */
    public function __construct(private array $zones = [], private $onResolve = null) {}

    public function resolve(string $host, float $timeout = 2.0): array
    {
        $this->timeouts[] = $timeout;
        if ($this->onResolve !== null) {
            ($this->onResolve)($host, $timeout);
        }
        $n = $this->calls[$host] = ($this->calls[$host] ?? 0) + 1;
        $entry = $this->zones[$host] ?? [];
        if ($entry === [] || is_string($entry[0])) {
            return $entry; // single static answer
        }

        return $entry[min($n, count($entry)) - 1];
    }

    public function totalCalls(): int
    {
        return array_sum($this->calls);
    }
}
