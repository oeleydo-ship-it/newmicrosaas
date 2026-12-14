<?php

namespace App\Console\Commands;

use App\Domain\Launch\Actions\FinalizeDailyRanking;
use App\Domain\Launch\Services\LaunchSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class FinalizeDailyRankingCommand extends Command
{
    protected $signature = 'launches:finalize-daily {--date= : Local date (YYYY-MM-DD) to finalize; defaults to yesterday in launch timezone}';

    protected $description = 'Write immutable daily launch rankings and awards for a completed launch day';

    public function handle(FinalizeDailyRanking $finalize): int
    {
        $tz = LaunchSettings::timezone();
        $raw = $this->option('date');
        $date = is_string($raw) && $raw !== ''
            ? CarbonImmutable::createFromFormat('!Y-m-d', $raw, $tz)
            : LaunchSettings::today()->subDay();

        $count = $finalize->handle($date);
        $this->info("Finalized {$count} launch ranking(s) for {$date->toDateString()} ({$tz}).");

        return self::SUCCESS;
    }
}
