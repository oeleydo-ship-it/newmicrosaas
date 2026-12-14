<?php

namespace App\Domain\Discovery\Data;

use App\Domain\Admin\Services\Settings;

final readonly class RankingWeights
{
    /**
     * @param  array<string, array{lookback_hours: float, half_life_hours: float, freshness_half_life_hours: float}>  $windows
     */
    public function __construct(
        public float $votes,
        public float $reviews,
        public float $freshness,
        public float $rating,
        public float $abusePenalty,
        public float $reviewHalfLifeDays,
        public array $windows,
    ) {}

    /** Build from config('ranking') with optional overrides in the same shape (used by tests). */
    public static function fromConfig(array $overrides = []): self
    {
        return self::fromArray(array_replace_recursive(config('ranking'), $overrides));
    }

    /** config('ranking') with platform Settings overrides ("ranking.weights.votes", "ranking.review_half_life_days"). */
    public static function fromSettings(Settings $settings): self
    {
        $cfg = config('ranking');
        foreach (array_keys($cfg['weights']) as $k) {
            $v = $settings->get('ranking.weights.'.$k);
            if (is_numeric($v) && $v >= 0) {
                $cfg['weights'][$k] = (float) $v;
            }
        }
        $hl = $settings->get('ranking.review_half_life_days');
        if (is_numeric($hl) && $hl > 0) {
            $cfg['review_half_life_days'] = (float) $hl;
        }

        return self::fromArray($cfg);
    }

    /** Minimum visible reviews for Top Rated (Settings override "ranking.top_rated.min_reviews"). */
    public static function topRatedMinReviews(?Settings $settings = null): int
    {
        $v = ($settings ?? app(Settings::class))->get('ranking.top_rated.min_reviews');

        return max(1, is_numeric($v) ? (int) $v : (int) config('ranking.top_rated.min_reviews'));
    }

    public static function fromArray(array $cfg): self
    {
        $w = $cfg['weights'];

        return new self(
            (float) $w['votes'], (float) $w['reviews'], (float) $w['freshness'], (float) $w['rating'], (float) $w['abuse_penalty'],
            (float) $cfg['review_half_life_days'], $cfg['windows'],
        );
    }

    /** @return array{lookback_hours: float, half_life_hours: float, freshness_half_life_hours: float} */
    public function window(TrendingWindow $w): array
    {
        return $this->windows[$w->value];
    }

    public function maxLookbackHours(): float
    {
        return (float) max(array_map(fn ($w) => $w['lookback_hours'], $this->windows));
    }
}
