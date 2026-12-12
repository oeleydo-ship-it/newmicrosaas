<?php

namespace Tests\Support\Ssrf;

use App\Support\Security\HttpTransport;
use App\Support\Security\TransportRequest;
use App\Support\Security\TransportResult;

/**
 * Scripted transport. Each script entry: status, headers, chunks (list<string>), primaryIp (optional),
 * or 'throw' => Throwable. Entries are consumed in order; the last one repeats if $repeatLast.
 */
class FakeTransport implements HttpTransport
{
    /** @var list<TransportRequest> */
    public array $requests = [];

    /** chunks actually delivered to the sink, per request */
    public array $delivered = [];

    /** @param list<array<string, mixed>> $script */
    public function __construct(private array $script, private bool $repeatLast = false)
    {
    }

    public function send(TransportRequest $request, callable $onHeaders, callable $onChunk): TransportResult
    {
        $i = count($this->requests);
        $this->requests[] = $request;
        $step = $this->script[$i] ?? ($this->repeatLast ? end($this->script) : null);
        if ($step === null) {
            throw new \LogicException('FakeTransport script exhausted at request #'.($i + 1));
        }
        if (isset($step['throw'])) {
            throw $step['throw'];
        }
        $headers = array_change_key_case($step['headers'] ?? [], CASE_LOWER);
        $this->delivered[$i] = 0;
        if ($onHeaders($step['status'] ?? 200, $headers) !== false) {
            foreach ($step['chunks'] ?? [] as $chunk) {
                $this->delivered[$i]++;
                if ($onChunk($chunk) === false) {
                    break;
                }
            }
        }

        return new TransportResult($step['status'] ?? 200, $headers, $step['primaryIp'] ?? $request->pinnedIp);
    }
}
