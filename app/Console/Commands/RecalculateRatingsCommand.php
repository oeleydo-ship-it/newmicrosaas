<?php

namespace App\Console\Commands;

use App\Domain\Community\Actions\RecalculateAllRatings;
use Illuminate\Console\Command;

class RecalculateRatingsCommand extends Command
{
    protected $signature = 'community:recalc-ratings';

    protected $description = 'Recompute rating_avg, reviews_count and the Bayesian weighted_rating of every reviewed product';

    public function handle(RecalculateAllRatings $action): int
    {
        $this->info('Recalculated '.$action->handle().' product(s).');

        return self::SUCCESS;
    }
}
