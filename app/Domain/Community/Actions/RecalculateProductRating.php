<?php

namespace App\Domain\Community\Actions;

use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Jobs\ReindexProductVotes;
use App\Domain\Community\Services\RatingCalculator;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes products.rating_avg / reviews_count / weighted_rating from the visible (not hidden, not deleted) reviews.
 *
 * Meant to run inside the caller's transaction (the write is a raw UPDATE so no Product model events fire). The
 * home-feed cache is flushed and the search index refresh is queued (debounced) after commit.
 */
class RecalculateProductRating
{
    /**
     * Takes the product row lock. Lock order everywhere is product row first, then review rows, so writers of one
     * product are serialised (under READ COMMITTED the later one then sees the earlier one's committed reviews) and
     * cannot deadlock. Re-entrant within a transaction. Call it BEFORE changing a review.
     */
    public function lock(int $productId): void
    {
        DB::selectOne('select id from products where id = ? for update', [$productId]);
    }

    public function handle(int $productId): void
    {
        $this->lock($productId); // before the aggregate read, so every caller (merge, nightly) is serialised
        $row = DB::selectOne(
            'select count(*) as n, avg(rating) as avg from reviews where product_id = ? and hidden_at is null and deleted_at is null',
            [$productId],
        );
        $n = (int) $row->n;

        if ($n === 0) {
            DB::table('products')->where('id', $productId)->update(['rating_avg' => null, 'reviews_count' => 0, 'weighted_rating' => null]);
        } else {
            $avg = (float) $row->avg;
            $weighted = RatingCalculator::bayesian($avg, $n, RatingCalculator::globalMean(fresh: true));
            DB::table('products')->where('id', $productId)->update([
                'rating_avg' => round($avg, 2),
                'reviews_count' => $n,
                'weighted_rating' => round($weighted, 4),
            ]);
        }

        DB::afterCommit(fn () => HomeFeed::forget());
        ReindexProductVotes::schedule($productId);
    }
}
