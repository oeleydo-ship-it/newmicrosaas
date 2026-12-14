<?php

namespace App\Domain\Launch\Services;

use App\Domain\Launch\Models\LaunchRanking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads daily, weekly and monthly launch rankings strictly from immutable launch_rankings snapshots.
 */
final class LaunchRankingService
{
    /** @return Collection<int, LaunchRanking> */
    public function daily(CarbonImmutable|string $localDate): Collection
    {
        $dateStr = $localDate instanceof CarbonImmutable
            ? $localDate->setTimezone(LaunchSettings::timezone())->toDateString()
            : $localDate;

        return LaunchRanking::query()
            ->whereDate('date', $dateStr)
            ->with(['launch.product:id,name,slug,logo_path'])
            ->orderBy('rank')
            ->get();
    }

    /**
     * Weekly leaderboard built from daily snapshots for [weekStart, weekStart + 6 days].
     *
     * @return Collection<int, array{rank: int, launch_id: int, votes: int, best_daily_rank: int}>
     */
    public function weekly(CarbonImmutable $weekStartLocal): Collection
    {
        $tz = LaunchSettings::timezone();
        $from = $weekStartLocal->setTimezone($tz)->toDateString();
        $to = $weekStartLocal->setTimezone($tz)->addDays(6)->toDateString();

        return $this->aggregateRange($from, $to);
    }

    /**
     * Monthly leaderboard built from daily snapshots for a calendar month.
     *
     * @return Collection<int, array{rank: int, launch_id: int, votes: int, best_daily_rank: int}>
     */
    public function monthly(int $year, int $month): Collection
    {
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, LaunchSettings::timezone());
        $from = $start->toDateString();
        $to = $start->endOfMonth()->toDateString();

        return $this->aggregateRange($from, $to);
    }

    /** @return Collection<int, array{rank: int, launch_id: int, votes: int, best_daily_rank: int}> */
    private function aggregateRange(string $fromDate, string $toDate): Collection
    {
        $rows = DB::table('launch_rankings')
            ->selectRaw('launch_id, sum(votes)::int as total_votes, min(rank)::int as best_daily_rank')
            ->whereDate('date', '>=', $fromDate)
            ->whereDate('date', '<=', $toDate)
            ->groupBy('launch_id')
            ->orderByDesc('total_votes')
            ->orderBy('best_daily_rank')
            ->orderBy('launch_id')
            ->get();

        return $rows->values()->map(fn ($row, int $i) => [
            'rank' => $i + 1,
            'launch_id' => (int) $row->launch_id,
            'votes' => (int) $row->total_votes,
            'best_daily_rank' => (int) $row->best_daily_rank,
        ]);
    }
}
