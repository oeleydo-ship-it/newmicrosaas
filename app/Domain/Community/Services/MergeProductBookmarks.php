<?php

namespace App\Domain\Community\Services;

use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

/** Registers the bookmarks mover with the product-merge registry (a user who saved both keeps one bookmark). */
class MergeProductBookmarks
{
    public static function register(): void
    {
        MergeProducts::register('bookmarks', function (Product $keep, Product $drop): void {
            DB::statement(
                'insert into bookmarks (user_id, product_id, created_at) select user_id, ?, created_at from bookmarks where product_id = ? on conflict (user_id, product_id) do nothing',
                [$keep->getKey(), $drop->getKey()],
            );
            DB::table('bookmarks')->where('product_id', $drop->getKey())->delete();
        });
    }
}
