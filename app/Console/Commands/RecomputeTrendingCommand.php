<?php

namespace App\Console\Commands;

use App\Domain\Discovery\Jobs\RecomputeTrending;
use App\Domain\Discovery\Services\TrendingRecomputer;
use Illuminate\Console\Command;

class RecomputeTrendingCommand extends Command
{
    protected $signature = 'ranking:recompute {--now : Run inline instead of queueing (initial backfill after deploy)}';

    protected $description = 'Recompute stored trending scores (the scheduler queues this every 10 minutes)';

    public function handle(TrendingRecomputer $recomputer): int
    {
        if ($this->option('now')) {
            $r = $recomputer->run();
            $this->info("Scored {$r['scored']}, wrote {$r['written']}, reindexed {$r['reindexed']}.");
        } else {
            RecomputeTrending::dispatch();
            $this->info('Queued.');
        }

        return self::SUCCESS;
    }
}
