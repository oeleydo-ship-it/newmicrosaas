<?php

namespace App\Domain\Community\Actions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Data\VoteState;
use App\Domain\Community\Jobs\ReindexProductVotes;
use App\Domain\SocialProof\Models\SocialProofEvent;
use App\Domain\SocialProof\Services\SocialProofRecorder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent vote setter (despite the name, repeated calls never flip the state).
 *
 * The unique (user_id, product_id) key is the source of truth: the insert uses ON CONFLICT DO NOTHING, and the
 * denormalised products.votes_count is adjusted only when a row was actually inserted/deleted, inside the same
 * transaction. Concurrent double-clicks therefore yield one row and a correct counter. Raw statements are used
 * on purpose so a vote does not fire Product model events (search reindex, home-feed flush) per click.
 */
class ToggleProductVote
{
    public function handle(User $user, Product $product, bool $voted = true): VoteState
    {
        return DB::transaction(function () use ($user, $product, $voted) {
            if ($voted) {
                $changed = DB::affectingStatement(
                    'insert into product_votes (user_id, product_id, created_at) values (?, ?, ?) on conflict (user_id, product_id) do nothing',
                    [$user->getKey(), $product->getKey(), now()],
                ) === 1;
                $delta = '+ 1';
            } else {
                $changed = DB::table('product_votes')->where('user_id', $user->getKey())->where('product_id', $product->getKey())->delete() === 1;
                $delta = '- 1';
            }

            if ($changed) {
                $count = (int) DB::scalar(
                    "update products set votes_count = greatest(votes_count {$delta}, 0) where id = ? returning votes_count",
                    [$product->getKey()],
                );
            } else {
                $count = (int) DB::table('products')->where('id', $product->getKey())->value('votes_count');
            }

            if ($changed) {
                ReindexProductVotes::schedule($product->getKey()); // debounced, after commit, off the request
            }
            if ($changed && $voted) {
                app(SocialProofRecorder::class)->record((int) $product->getKey(), SocialProofEvent::UPVOTE);
            }

            return new VoteState($voted, $count, $changed);
        });
    }
}
