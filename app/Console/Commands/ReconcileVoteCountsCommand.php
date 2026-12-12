<?php

namespace App\Console\Commands;

use App\Domain\Community\Actions\ReconcileVoteCounts;
use Illuminate\Console\Command;

class ReconcileVoteCountsCommand extends Command
{
    protected $signature = 'community:reconcile-votes';

    protected $description = 'Recompute products.votes_count from product_votes (scheduled nightly)';

    public function handle(ReconcileVoteCounts $reconcile): int
    {
        $this->info('Corrected vote counts on '.$reconcile->handle().' product(s).');

        return self::SUCCESS;
    }
}
