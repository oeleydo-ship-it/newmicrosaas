<?php

use App\Domain\Discovery\Data\ProductSignals;
use App\Domain\Discovery\Data\RankingWeights;
use App\Domain\Discovery\Data\TrendingWindow;
use App\Domain\Discovery\Services\TrendingScorer;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

function nowAt(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC');
}

/** @param array<int,int> $votes hours-ago => count */
function sig(array $votes = [], array $flagged = [], array $reviews = [], ?int $publishedHoursAgo = null, ?float $wr = null, int $reviewsCount = 0): ProductSignals
{
    $bucket = fn (array $m) => collect($m)->mapWithKeys(fn ($n, $h) => [nowAt()->subHours($h)->getTimestamp() => $n])->all();

    return new ProductSignals(
        publishedAt: $publishedHoursAgo === null ? null : nowAt()->subHours($publishedHoursAgo),
        weightedRating: $wr,
        reviewsCount: $reviewsCount,
        voteBuckets: $bucket($votes),
        flaggedVoteBuckets: $bucket($flagged),
        reviewBuckets: $bucket($reviews),
    );
}

function scorer(array $overrides = []): TrendingScorer
{
    return new TrendingScorer(RankingWeights::fromConfig($overrides));
}

it('ranks a newer moderately-voted product above an old high-vote one', function () {
    $old = sig(votes: [24 * 90 => 50], publishedHoursAgo: 24 * 200);
    $new = sig(votes: [2 => 8], publishedHoursAgo: 4);

    foreach ([TrendingWindow::Week, TrendingWindow::Month, TrendingWindow::All] as $w) {
        expect(scorer()->score($new, nowAt(), $w))->toBeGreaterThan(scorer()->score($old, nowAt(), $w));
    }
});

it('excludes flagged votes and penalises them', function () {
    $clean = sig(votes: [1 => 5]);
    $flaggedOnly = sig(flagged: [1 => 50]);
    $mixed = sig(votes: [1 => 5], flagged: [1 => 50]);

    expect(scorer()->score($flaggedOnly, nowAt()))->toBe(0.0)
        ->and(scorer()->score($mixed, nowAt()))->toBeLessThan(scorer()->score($clean, nowAt()));
});

it('is deterministic for a fixed now', function () {
    $s = sig(votes: [1 => 3, 30 => 4], reviews: [48 => 2], publishedHoursAgo: 10, wr: 4.2, reviewsCount: 4);

    expect(scorer()->score($s, nowAt()))->toBe(scorer()->score($s, nowAt()));
});

it('changes with the configured weights', function () {
    $s = sig(votes: [1 => 5], reviews: [5 => 2], publishedHoursAgo: 3, wr: 4.5, reviewsCount: 5);

    $base = scorer()->score($s, nowAt());
    expect(scorer(['weights' => ['votes' => 5.0]])->score($s, nowAt()))->toBeGreaterThan($base)
        ->and(scorer(['weights' => ['freshness' => 0.0]])->score($s, nowAt()))->toBeLessThan($base)
        ->and(scorer(['weights' => ['rating' => 0.0]])->score($s, nowAt()))->toBeLessThan($base)
        ->and(scorer(['weights' => ['reviews' => 0.0]])->score($s, nowAt()))->toBeLessThan($base);
});

it('decays votes exponentially with the window half-life', function () {
    $half = scorer(['weights' => ['freshness' => 0.0, 'reviews' => 0.0]]);
    $hl = (float) config('ranking.windows.week.half_life_hours');

    $fresh = $half->score(sig(votes: [0 => 10]), nowAt(), TrendingWindow::Week);
    $aged = $half->score(sig(votes: [(int) $hl => 10]), nowAt(), TrendingWindow::Week);

    expect($aged)->toEqualWithDelta($fresh / 2, 0.001);
});

it('ignores votes outside the window lookback', function () {
    $s = sig(votes: [30 => 10]);

    expect(scorer()->score($s, nowAt(), TrendingWindow::Today))->toBe(0.0)
        ->and(scorer()->score($s, nowAt(), TrendingWindow::Week))->toBeGreaterThan(0.0);
});

it('scores zero for a product with no signals and never divides by zero', function () {
    $empty = sig();

    foreach (TrendingWindow::cases() as $w) {
        expect(scorer()->score($empty, nowAt(), $w))->toBe(0.0);
    }
});

it('does not let a rating alone produce a score, and boosts activity by quality', function () {
    $ratedIdle = sig(wr: 4.9, reviewsCount: 40);
    $low = sig(votes: [1 => 5], wr: 2.0, reviewsCount: 10);
    $high = sig(votes: [1 => 5], wr: 4.8, reviewsCount: 10);

    expect(scorer()->score($ratedIdle, nowAt()))->toBe(0.0)
        ->and(scorer()->score($high, nowAt()))->toBeGreaterThan(scorer()->score($low, nowAt()));
});

it('scores all four windows at once', function () {
    $all = scorer()->scoreAll(sig(votes: [1 => 5]), nowAt());

    expect(array_keys($all))->toBe(['today', 'week', 'month', 'all']);
});
