<?php

namespace App\Domain\Community\Services;

use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

/** Registers the product_votes mover with the product-merge registry. */
class MergeProductVotes
{
    public static function register(): void
    {
        MergeProducts::register('votes', function (Product $keep, Product $drop): void {
            // Copy the dropped product's votes (a user who voted for both keeps just one), then recompute both counters.
            DB::statement(
                'insert into product_votes (user_id, product_id, created_at) select user_id, ?, created_at from product_votes where product_id = ? on conflict (user_id, product_id) do nothing',
                [$keep->getKey(), $drop->getKey()],
            );
            DB::table('product_votes')->where('product_id', $drop->getKey())->delete();
            DB::statement('update products set votes_count = (select count(*) from product_votes where product_id = products.id) where id in (?, ?)', [$keep->getKey(), $drop->getKey()]);
            $keep->votes_count = (int) DB::table('products')->where('id', $keep->getKey())->value('votes_count');
        });
    }
}
