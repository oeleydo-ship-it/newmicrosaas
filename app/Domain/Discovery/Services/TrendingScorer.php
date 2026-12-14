<?php

namespace App\Domain\Discovery\Services;

use App\Domain\Discovery\Data\ProductSignals;
use App\Domain\Discovery\Data\RankingWeights;
use App\Domain\Discovery\Data\TrendingWindow;
use Carbon\CarbonImmutable;

/** Pure scoring (no I/O): see config/ranking.php for the formula. Deterministic for a fixed $now. */
class TrendingScorer
{
    public const MIN_SCORE = 0.001;

    public function __construct(private readonly RankingWeights $weights) {}

    public function score(ProductSignals $s, CarbonImmutable $now, TrendingWindow $window = TrendingWindow::All): float
    {
        $w = $this->weights;
        $cfg = $w->window($window);
        $lookback = $cfg['lookback_hours'] * 3600;
        $nowTs = $now->getTimestamp();

        $votes = $this->decayed($s->voteBuckets, $nowTs, $lookback, $cfg['half_life_hours'] * 3600);
        $flagged = $this->decayed($s->flaggedVoteBuckets, $nowTs, $lookback, $cfg['half_life_hours'] * 3600);
        $reviews = $this->decayed($s->reviewBuckets, $nowTs, $lookback, $w->reviewHalfLifeDays * 86400);

        $freshness = 0.0;
        if ($s->publishedAt !== null) {
            $age = max(0, $nowTs - $s->publishedAt->getTimestamp());
            if ($age <= $lookback) {
                $freshness = $this->decay($age, $cfg['freshness_half_life_hours'] * 3600);
            }
        }

        $quality = ($s->reviewsCount > 0 && $s->weightedRating !== null) ? min(1.0, max(0.0, ($s->weightedRating - 1.0) / 4.0)) : 0.0;
        $activity = $w->votes * $votes + $w->reviews * $reviews + $w->freshness * $freshness;
        $score = $activity * (1.0 + $w->rating * $quality) - $w->abusePenalty * $flagged;

        // Tiny residues (a year-old freshness tail) are 0, so idle products are never rewritten on every run.
        return $score < self::MIN_SCORE ? 0.0 : round($score, 6);
    }

    /** @return array<string, float> window value => score, in TrendingWindow order */
    public function scoreAll(ProductSignals $s, CarbonImmutable $now): array
    {
        $out = [];
        foreach (TrendingWindow::cases() as $window) {
            $out[$window->value] = $this->score($s, $now, $window);
        }

        return $out;
    }

    /** @param array<int,int> $buckets */
    private function decayed(array $buckets, int $nowTs, float $lookbackSeconds, float $halfLifeSeconds): float
    {
        $sum = 0.0;
        foreach ($buckets as $ts => $n) {
            $age = max(0, $nowTs - (int) $ts);
            if ($age > $lookbackSeconds) {
                continue;
            }
            $sum += $n * $this->decay($age, $halfLifeSeconds);
        }

        return $sum;
    }

    private function decay(float $ageSeconds, float $halfLifeSeconds): float
    {
        return $halfLifeSeconds <= 0 ? 0.0 : 0.5 ** ($ageSeconds / $halfLifeSeconds);
    }
}
