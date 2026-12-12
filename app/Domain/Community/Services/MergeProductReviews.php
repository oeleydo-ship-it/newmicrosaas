<?php

namespace App\Domain\Community\Services;

use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Actions\RecalculateProductRating;
use Illuminate\Support\Facades\DB;

/** Registers the reviews mover with the product-merge registry (votes, reports and revisions follow their review). */
class MergeProductReviews
{
    public static function register(): void
    {
        MergeProducts::register('reviews', function (Product $keep, Product $drop): void {
            // A user with a live review on BOTH products keeps the newest one; the older is soft-deleted.
            $pairs = DB::select(
                'select k.id as keep_id, k.created_at as keep_at, d.id as drop_id, d.created_at as drop_at
                 from reviews k join reviews d on d.user_id = k.user_id
                 where k.product_id = ? and d.product_id = ? and k.deleted_at is null and d.deleted_at is null',
                [$keep->getKey(), $drop->getKey()],
            );
            foreach ($pairs as $pair) {
                $dropWins = $pair->drop_at > $pair->keep_at || ($pair->drop_at === $pair->keep_at && $pair->drop_id > $pair->keep_id);
                DB::table('reviews')->where('id', $dropWins ? $pair->keep_id : $pair->drop_id)->update(['deleted_at' => now()]);
            }

            DB::table('reviews')->where('product_id', $drop->getKey())->update(['product_id' => $keep->getKey()]);

            $recalc = app(RecalculateProductRating::class);
            $recalc->handle($drop->getKey());
            $recalc->handle($keep->getKey());

            // Keep the in-memory model in step so MergeProducts' final save() does not write stale values back.
            $fresh = (array) DB::table('products')->where('id', $keep->getKey())->first(['rating_avg', 'reviews_count', 'weighted_rating']);
            $keep->setRawAttributes(array_merge($keep->getAttributes(), $fresh), true);
        });
    }
}
