<?php

namespace App\Domain\Discovery\Jobs;

use App\Domain\Discovery\Services\TrendingRecomputer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Scheduled every 10 minutes (routes/console.php). Unique so a slow run is never overlapped by the next tick. */
class RecomputeTrending implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 600;

    public function handle(TrendingRecomputer $recomputer): void
    {
        $recomputer->run();
    }
}
