<?php

namespace App\Domain\Community\Jobs;

use App\Domain\Catalog\Models\Product;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pushes a product's new votes_count to the search index (the popular/trending/rated sorts use it).
 *
 * Debounced per product: the job is delayed by DELAY seconds and is unique until it starts processing, so a burst of
 * votes queues ONE job, and any vote that lands after it started queues the next. Search therefore lags votes by at
 * most DELAY seconds plus queue latency. The index call never happens inside the HTTP request.
 */
class ReindexProductVotes implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const DELAY = 30;

    public int $tries = 3;

    public int $uniqueFor = 300; // safety net if a worker dies between acquiring the lock and starting the job

    public function __construct(public readonly int $productId) {}

    public static function schedule(int $productId): void
    {
        self::dispatch($productId)->delay(now()->addSeconds(self::DELAY))->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->productId;
    }

    public function handle(): void
    {
        Product::query()->find($this->productId)?->reindex(); // reads the current row; skips non-published products
    }
}
