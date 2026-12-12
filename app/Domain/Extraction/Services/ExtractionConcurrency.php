<?php

namespace App\Domain\Extraction\Services;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Throwable;

/**
 * Global cap on simultaneously running extractions, shared by every worker.
 *
 * Production (config submission.concurrency_store = "redis"): one sorted set of leases `"{submissionId}|{token}"`
 * scored by expiry (ms). Every operation is a single Lua script, so it is atomic: expired leases are pruned with
 * Redis TIME (no clock skew between workers), the cap is checked, and the lease is added in one step.
 *   - acquire(): idempotent per submission (a retry replaces its own earlier lease and refreshes the TTL); a crashed
 *     worker's lease simply expires.
 *   - release(): ZREM of exactly "{id}|{token}" held by THIS service instance, so a late release after expiry cannot
 *     free a slot that now belongs to another holder (its token differs).
 *   - inUse(): one ZCARD after pruning (no N sequential GETs).
 * Other stores (tests, single-process dev) use the same lease semantics over cache keys guarded by a cache lock.
 *
 * The service is a container singleton: acquire() and release() in the same job share the lease token.
 *
 * Redis outage: acquire/release/inUse throw ConcurrencyUnavailable (and log a warning with the reason). The job must
 * treat that as "could not get a slot": `$this->release(30)` back to the queue, never run unbounded.
 *
 * Usage inside the extraction job (Task 9):
 *     if (! $concurrency->acquire($id)) { $this->release(30); return; }
 *     try { ... } finally { $concurrency->release($id); }
 */
class ExtractionConcurrency
{
    private const ACQUIRE = <<<'LUA'
local t = redis.call('TIME')
local now = tonumber(t[1]) * 1000 + math.floor(tonumber(t[2]) / 1000)
redis.call('ZREMRANGEBYSCORE', KEYS[1], '-inf', now)
local members = redis.call('ZRANGE', KEYS[1], 0, -1)
local mine = ARGV[1] .. '|'
for _, m in ipairs(members) do
  if string.sub(m, 1, #mine) == mine then
    redis.call('ZREM', KEYS[1], m)
    redis.call('ZADD', KEYS[1], now + tonumber(ARGV[3]), mine .. ARGV[2])
    redis.call('PEXPIRE', KEYS[1], tonumber(ARGV[3]))
    return 1
  end
end
if #members >= tonumber(ARGV[4]) then
  return 0
end
redis.call('ZADD', KEYS[1], now + tonumber(ARGV[3]), mine .. ARGV[2])
redis.call('PEXPIRE', KEYS[1], tonumber(ARGV[3]))
return 1
LUA;

    private const COUNT = <<<'LUA'
local t = redis.call('TIME')
local now = tonumber(t[1]) * 1000 + math.floor(tonumber(t[2]) / 1000)
redis.call('ZREMRANGEBYSCORE', KEYS[1], '-inf', now)
return redis.call('ZCARD', KEYS[1])
LUA;

    /** @var array<int, string> submissionId => lease token held by this instance */
    private array $tokens = [];

    public function acquire(int $submissionId): bool
    {
        $token = Str::random(24);
        $ttl = max(1, (int) config('submission.slot_ttl', 300));

        $ok = $this->guard('acquire', $submissionId, fn () => $this->usesRedis()
            ? (bool) $this->redis()->eval(self::ACQUIRE, 1, $this->key(), (string) $submissionId, $token, $ttl * 1000, $this->max())
            : $this->acquireCache($submissionId, $token, $ttl));

        if ($ok) {
            $this->tokens[$submissionId] = $token;
        }

        return $ok;
    }

    /** Free the lease this instance holds for the submission. A lease that expired or was replaced is left alone. */
    public function release(int $submissionId): void
    {
        $token = $this->tokens[$submissionId] ?? null;
        if ($token === null) {
            return;
        }
        unset($this->tokens[$submissionId]);

        $this->guard('release', $submissionId, function () use ($submissionId, $token) {
            if ($this->usesRedis()) {
                $this->redis()->zrem($this->key(), $submissionId.'|'.$token);
            } else {
                $this->releaseCache($submissionId, $token);
            }
        });
    }

    public function inUse(): int
    {
        return (int) $this->guard('inUse', null, function () {
            if ($this->usesRedis()) {
                return $this->redis()->eval(self::COUNT, 1, $this->key());
            }
            $used = 0;
            foreach (range(0, $this->max() - 1) as $i) {
                $used += $this->cache()->get('extraction:slot:'.$i) !== null ? 1 : 0;
            }

            return $used;
        });
    }

    // ---- cache-store implementation (non-redis stores), serialized with a cache lock ----

    private function acquireCache(int $id, string $token, int $ttl): bool
    {
        return $this->cache()->lock('extraction:mutex', 5)->block(3, function () use ($id, $token, $ttl) {
            $free = null;
            for ($i = 0; $i < $this->max(); $i++) {
                $v = $this->cache()->get('extraction:slot:'.$i);
                if (is_string($v) && str_starts_with($v, $id.'|')) {
                    $this->cache()->put('extraction:slot:'.$i, $id.'|'.$token, $ttl);

                    return true;
                }
                if ($v === null && $free === null) {
                    $free = $i;
                }
            }
            if ($free === null) {
                return false;
            }
            $this->cache()->put('extraction:slot:'.$free, $id.'|'.$token, $ttl);

            return true;
        });
    }

    private function releaseCache(int $id, string $token): void
    {
        $this->cache()->lock('extraction:mutex', 5)->block(3, function () use ($id, $token) {
            for ($i = 0, $n = $this->max() + 32; $i < $n; $i++) {
                if ($this->cache()->get('extraction:slot:'.$i) === $id.'|'.$token) {
                    $this->cache()->forget('extraction:slot:'.$i);
                }
            }
        });
    }

    // ---- plumbing ----

    private function guard(string $op, ?int $id, callable $fn): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            Log::warning('Extraction concurrency store unavailable.', [
                'reason' => 'concurrency_store_unavailable', 'operation' => $op, 'submission_id' => $id, 'error' => $e::class,
            ]);

            throw new ConcurrencyUnavailable('Extraction concurrency store unavailable.', 0, $e);
        }
    }

    private function usesRedis(): bool
    {
        return config('submission.concurrency_store') === 'redis';
    }

    private function redis()
    {
        return Redis::connection(config('submission.redis_connection', 'default'));
    }

    private function key(): string
    {
        return config('submission.redis_prefix', 'extraction').':leases';
    }

    private function max(): int
    {
        return max(1, (int) config('submission.max_concurrent_extractions', 5));
    }

    private function cache(): Repository
    {
        return Cache::store(config('submission.concurrency_store'));
    }
}
