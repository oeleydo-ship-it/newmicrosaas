<?php

namespace App\Domain\Discovery\Data;

use Carbon\CarbonImmutable;

/**
 * Everything the scorer knows about one product. Event times are bucketed (unix timestamp => count) so a product
 * with thousands of votes costs a handful of rows.
 */
final readonly class ProductSignals
{
    /**
     * @param  array<int,int>  $voteBuckets  unflagged unique votes
     * @param  array<int,int>  $flaggedVoteBuckets  votes from accounts with an unresolved abuse flag
     * @param  array<int,int>  $reviewBuckets  visible (not hidden, not deleted) reviews
     */
    public function __construct(
        public ?CarbonImmutable $publishedAt,
        public ?float $weightedRating,
        public int $reviewsCount,
        public array $voteBuckets = [],
        public array $flaggedVoteBuckets = [],
        public array $reviewBuckets = [],
    ) {}
}
