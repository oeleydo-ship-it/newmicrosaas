<?php

namespace App\Domain\Tools\Jobs;

use App\Domain\Tools\Models\SiteScan;
use App\Domain\Tools\Services\SiteCrawler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One slice of a site scan: works for a minute at most, then queues the next slice. Progress lives in the page rows. */
final class RunSiteScan implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public readonly int $scanId) {}

    public function handle(SiteCrawler $crawler): void
    {
        $scan = SiteScan::query()->find($this->scanId);
        if ($scan === null || $scan->isFinished()) {
            return; // deleted by its owner, or already done
        }

        $deadline = microtime(true) + (int) config('site_scan.job_budget_seconds');
        if ($scan->status === SiteScan::QUEUED && ! $crawler->begin($scan)) {
            return;
        }

        while ($crawler->next($scan)) {
            if (microtime(true) >= $deadline) {
                self::dispatch($this->scanId);

                return;
            }
            if (! SiteScan::query()->whereKey($scan->id)->exists()) {
                return;
            }
            usleep(max(0, (int) config('site_scan.delay_ms')) * 1000);
        }

        $crawler->finish($scan);
    }

    public function failed(?\Throwable $e): void
    {
        SiteScan::query()->whereKey($this->scanId)->whereIn('status', [SiteScan::QUEUED, SiteScan::RUNNING])
            ->update(['status' => SiteScan::FAILED, 'error' => 'The scan stopped unexpectedly. Please try again.', 'finished_at' => now(), 'updated_at' => now()]);
    }
}
