<?php

namespace App\Domain\Community\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Re-applies the current global mean C to every product that has (or should have) a rating, and repairs drifted
 * aggregates. C moves as reviews arrive, while a product's weighted_rating is only written when its own reviews change.
 */
class RecalculateAllRatings
{
    public function __construct(private RecalculateProductRating $recalc) {}

    public function handle(): int
    {
        $n = 0;
        DB::table('products')->where(fn ($q) => $q->where('reviews_count', '>', 0)->orWhereNotNull('rating_avg')->orWhereNotNull('weighted_rating'))
            ->orWhereExists(fn ($q) => $q->select(DB::raw(1))->from('reviews')->whereColumn('reviews.product_id', 'products.id')->whereNull('reviews.deleted_at'))
            ->orderBy('id')->select('id')
            ->chunkById(200, function ($rows) use (&$n) {
                foreach ($rows as $row) {
                    DB::transaction(fn () => $this->recalc->handle($row->id));
                    $n++;
                }
            });

        return $n;
    }
}
