<?php

/*
 * Ranking: trending score + top-rated threshold. Everything here can be overridden at runtime from the platform
 * Settings table with the key "ranking.<path>" (e.g. "ranking.weights.votes"); see RankingWeights::fromSettings().
 *
 * score(window) = max(0, (votes + reviews + freshness) * (1 + rating * quality) - abuse_penalty * flagged)
 *   votes      sum over unique valid votes inside the window of 0.5 ^ (age / window.half_life_hours)
 *   reviews    sum over visible reviews inside the window of 0.5 ^ (age / review_half_life_days)
 *   freshness  0.5 ^ (hours since publication / window.freshness_half_life_hours), only while inside the window
 *   quality    (weighted_rating - 1) / 4 in [0,1], 0 when the product has no reviews; ratings only amplify activity
 *   flagged    decayed count of votes cast by accounts with an unresolved abuse flag; those votes earn nothing
 */
return [
    'weights' => [
        'votes' => (float) env('RANKING_W_VOTES', 1.0),
        'reviews' => (float) env('RANKING_W_REVIEWS', 2.0),
        'freshness' => (float) env('RANKING_W_FRESHNESS', 3.0),
        'rating' => (float) env('RANKING_W_RATING', 0.5),
        'abuse_penalty' => (float) env('RANKING_W_ABUSE', 1.5),
    ],

    'review_half_life_days' => 14,

    'windows' => [
        'today' => ['lookback_hours' => 24, 'half_life_hours' => 6, 'freshness_half_life_hours' => 12],
        'week' => ['lookback_hours' => 168, 'half_life_hours' => 48, 'freshness_half_life_hours' => 72],
        'month' => ['lookback_hours' => 720, 'half_life_hours' => 168, 'freshness_half_life_hours' => 240],
        'all' => ['lookback_hours' => 8760, 'half_life_hours' => 720, 'freshness_half_life_hours' => 720],
    ],

    // Window used by the directory "trending" sort (the home page shows all four).
    'default_window' => 'week',

    // Top rated: a product needs at least this many visible reviews (and a computed weighted_rating) to be listed.
    'top_rated' => [
        'min_reviews' => (int) env('RANKING_TOP_RATED_MIN_REVIEWS', 3),
    ],

    // RecomputeTrending: a changed score is re-sent to the search index only when it moved by more than
    // max(min_abs_delta, min_rel_delta * larger score) in any window. Smaller drift is stored but not reindexed.
    'reindex' => [
        'min_abs_delta' => 0.05,
        'min_rel_delta' => 0.10,
    ],

    'chunk' => 500,
];
