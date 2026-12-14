<?php

namespace App\Domain\Launch\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Models\LaunchRanking;
use App\Domain\Launch\Services\LaunchSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Writes immutable daily launch_rankings snapshots for a local calendar date in the configured launch timezone.
 *
 * Rules:
 * - Second run for the same date is a no-op (existing snapshot is immutable and never modified).
 * - Only votes cast inside the exact local day [startUtc, endUtc) (DST-safe) count for that day.
 * - Votes from accounts with an unresolved abuse_flags row are excluded by the ranking rule.
 * - Rank #1 receives badge `product_of_the_day`; ranks #2-#5 receive `top_5`.
 */
final class FinalizeDailyRanking
{
    public const BADGE_PRODUCT_OF_THE_DAY = 'product_of_the_day';

    public const BADGE_TOP_5 = 'top_5';

    public function handle(CarbonImmutable $localDate): int
    {
        $tz = LaunchSettings::timezone();
        $dateStr = $localDate->setTimezone($tz)->toDateString();
        [$startUtc, $endUtc] = LaunchSettings::dayBounds($dateStr, $tz);

        return DB::transaction(function () use ($dateStr, $startUtc, $endUtc) {
            // Serialise concurrent finalisations for the same date.
            DB::statement("select pg_advisory_xact_lock(hashtext('launch_ranking:' || ?))", [$dateStr]);

            if (LaunchRanking::query()->whereDate('date', $dateStr)->exists()) {
                return 0;
            }

            $launchIds = Launch::query()
                ->whereDate('launch_date', $dateStr)
                ->whereIn('status', [LaunchStatus::Live->value, LaunchStatus::Ended->value])
                ->whereHas('product', fn ($q) => $q->where('status', ProductStatus::Published->value))
                ->pluck('id')
                ->all();

            if ($launchIds === []) {
                return 0;
            }

            // Count valid votes in [startUtc, endUtc) excluding users with unresolved abuse flags.
            $counts = DB::table('launch_votes as lv')
                ->selectRaw('lv.launch_id, count(*)::int as valid_votes')
                ->whereIn('lv.launch_id', $launchIds)
                ->where('lv.created_at', '>=', $startUtc)
                ->where('lv.created_at', '<', $endUtc)
                ->whereNotExists(function ($q) {
                    $q->selectRaw('1')
                        ->from('abuse_flags as af')
                        ->whereColumn('af.user_id', 'lv.user_id')
                        ->whereNull('af.resolved_at');
                })
                ->groupBy('lv.launch_id')
                ->pluck('valid_votes', 'launch_id')
                ->all();

            $ranked = collect($launchIds)
                ->map(fn (int $id) => ['launch_id' => $id, 'votes' => (int) ($counts[$id] ?? 0)])
                ->sort(fn (array $a, array $b) => ($b['votes'] <=> $a['votes']) ?: ($a['launch_id'] <=> $b['launch_id']))
                ->values();

            $now = now();
            $rows = [];
            foreach ($ranked as $index => $item) {
                $rank = $index + 1;
                $badge = match (true) {
                    $rank === 1 => self::BADGE_PRODUCT_OF_THE_DAY,
                    $rank <= 5 => self::BADGE_TOP_5,
                    default => null,
                };

                $rows[] = [
                    'date' => $dateStr,
                    'launch_id' => $item['launch_id'],
                    'rank' => $rank,
                    'votes' => $item['votes'],
                    'badge' => $badge,
                    'created_at' => $now,
                ];
            }

            DB::table('launch_rankings')->insert($rows);

            DB::table('launches')
                ->whereIn('id', $launchIds)
                ->update([
                    'status' => LaunchStatus::Ended->value,
                    'ended_at' => DB::raw('coalesce(ended_at, now())'),
                    'finalized_at' => $now,
                    'updated_at' => $now,
                ]);

            return count($rows);
        });
    }
}
