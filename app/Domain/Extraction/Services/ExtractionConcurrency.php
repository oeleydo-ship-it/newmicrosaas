<?php

namespace App\Domain\Extraction\Services;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Global cap on simultaneously running extractions, shared by every worker through the cache store
 * (config submission.concurrency_store, redis in production).
 *
 * The cap is N slot keys; a slot is taken with an atomic add() (SET NX) carrying a TTL, so a worker that crashes
 * without releasing frees its slot when the TTL lapses. Usage inside the extraction job (Task 9):
 *
 *     if (! $concurrency->acquire($this->submissionId)) { $this->release(30); return; }
 *     try { ... } finally { $concurrency->release($this->submissionId); }
 *
 * acquire() is idempotent for a holder (it refreshes the TTL), so a retried job does not consume a second slot.
 */
class ExtractionConcurrency
{
    private const PREFIX = 'extraction:slot:';

    public function acquire(int $submissionId): bool
    {
        $store = $this->store();
        $holder = (string) $submissionId;
        $ttl = max(1, (int) config('submission.slot_ttl', 300));
        $max = $this->max();

        for ($i = 0; $i < $max; $i++) {
            if ((string) $store->get(self::PREFIX.$i) === $holder) {
                $store->put(self::PREFIX.$i, $holder, $ttl);

                return true;
            }
        }
        for ($i = 0; $i < $max; $i++) {
            if ($store->add(self::PREFIX.$i, $holder, $ttl)) {
                return true;
            }
        }

        return false;
    }

    /** Free every slot held by this submission. Releasing a slot you do not hold does nothing. */
    public function release(int $submissionId): void
    {
        $store = $this->store();
        $holder = (string) $submissionId;

        // Scan the larger of the configured max and a safety margin so lowering the cap cannot strand a slot.
        for ($i = 0, $n = $this->max() + 32; $i < $n; $i++) {
            if ((string) $store->get(self::PREFIX.$i) === $holder) {
                $store->forget(self::PREFIX.$i);
            }
        }
    }

    public function inUse(): int
    {
        $store = $this->store();
        $used = 0;
        for ($i = 0; $i < $this->max(); $i++) {
            if ($store->get(self::PREFIX.$i) !== null) {
                $used++;
            }
        }

        return $used;
    }

    private function max(): int
    {
        return max(1, (int) config('submission.max_concurrent_extractions', 5));
    }

    private function store(): Repository
    {
        return Cache::store(config('submission.concurrency_store'));
    }
}
