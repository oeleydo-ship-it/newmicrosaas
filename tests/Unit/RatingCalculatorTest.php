<?php

use App\Domain\Community\Services\RatingCalculator;
use Tests\TestCase;

uses(TestCase::class);

it('returns the global mean with zero reviews (no division by zero)', function () {
    expect(RatingCalculator::bayesian(0.0, 0, 3.4))->toBe(3.4)
        ->and(RatingCalculator::bayesian(5.0, 0, 3.0, 0))->toBe(3.0);
});

it('applies (m*C + n*avg) / (m + n)', function () {
    expect(RatingCalculator::bayesian(4.0, 5, 3.0, 5))->toEqualWithDelta(3.5, 0.0001);
});

it('ranks one five-star review below fifty four-star reviews', function () {
    $c = 3.5;
    expect(RatingCalculator::bayesian(5.0, 1, $c, 5))->toBeLessThan(RatingCalculator::bayesian(4.0, 50, $c, 5));
});

it('converges to the raw average as the review count grows', function () {
    expect(RatingCalculator::bayesian(4.5, 100000, 3.0, 5))->toEqualWithDelta(4.5, 0.001);
});
