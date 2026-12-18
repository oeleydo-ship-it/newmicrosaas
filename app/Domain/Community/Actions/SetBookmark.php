<?php

namespace App\Domain\Community\Actions;

use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent bookmark setter. The unique (user_id, product_id) key is the source of truth: adding uses
 * INSERT ... ON CONFLICT DO NOTHING, so two concurrent adds yield one row and never a 500. Bookmarks are private.
 */
class SetBookmark
{
    /** @return bool true when a row was inserted/deleted */
    public function handle(User $user, Product $product, bool $bookmarked): bool
    {
        if ($bookmarked) {
            $added = DB::affectingStatement(
                'insert into bookmarks (user_id, product_id, created_at) values (?, ?, ?) on conflict (user_id, product_id) do nothing',
                [$user->getKey(), $product->getKey(), now()],
            ) === 1;
            if ($added) {
                app(\App\Domain\SocialProof\Services\SocialProofRecorder::class)
                    ->record((int) $product->getKey(), \App\Domain\SocialProof\Models\SocialProofEvent::BOOKMARK);
            }

            return $added;
        }

        return DB::table('bookmarks')->where('user_id', $user->getKey())->where('product_id', $product->getKey())->delete() === 1;
    }
}
