<?php

namespace App\Domain\Launch\Jobs;

use App\Domain\Launch\Actions\FinalizeDailyRanking;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class FinalizeDailyRankingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $localDate) {}

    public function handle(FinalizeDailyRanking $finalize): void
    {
        $finalize->handle(CarbonImmutable::parse($this->localDate));
    }
}
