<?php

namespace App\Console\Commands;

use App\Domain\Content\Models\BlogAiUsage;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use Illuminate\Console\Command;

class BlogPruneCommand extends Command
{
    protected $signature = 'blog:prune';

    protected $description = 'Delete old blog generation logs and checkpoints; close AI cost reservations of dead workers';

    public function handle(): int
    {
        // The worker died during the call, so it may have been billed: it stays counted at its maximum.
        BlogAiUsage::query()->where('status', 'reserved')->where('created_at', '<', now()->subHour())->update(['status' => 'unknown', 'updated_at' => now()]);
        $old = now()->subDays((int) config('blog.engine.log_keep_days'));
        BlogGenerationLog::query()->where('created_at', '<', $old)->delete();
        // Runs and costs are kept as history; only the bulky text checkpoints go.
        BlogGenerationRun::query()->whereNotIn('status', BlogGenerationRun::ACTIVE)->where('finished_at', '<', $old)->whereNotNull('state')->update(['state' => null]);

        return self::SUCCESS;
    }
}
