<?php

namespace App\Domain\Monitoring\Jobs;

use App\Domain\Monitoring\Models\UptimeMonitor;
use App\Domain\Monitoring\Services\UptimeChecker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** One uptime check. Unique per monitor so a slow site never piles up overlapping checks. */
class CheckUptime implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public int $uniqueFor = 120;

    public function __construct(public readonly int $monitorId) {}

    public function uniqueId(): string
    {
        return (string) $this->monitorId;
    }

    public function handle(UptimeChecker $checker): void
    {
        $monitor = UptimeMonitor::query()->find($this->monitorId);
        if ($monitor === null || ! $monitor->enabled) {
            return;
        }

        $checker->check($monitor);
    }
}
