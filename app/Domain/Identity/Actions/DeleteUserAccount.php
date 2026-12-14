<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Community\Jobs\ReindexProductVotes;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes an account. See docs/COMMUNITY.md ("Account deletion") for the full list.
 *
 * ANONYMISED (kept): the user's reviews, including hidden and self-deleted ones: rating, title, body and any owner
 *   response stay, user_id becomes NULL (shown as "Deleted user"). Because they stay, ratings need no recalculation.
 * REMOVED: product votes (products.votes_count is recomputed from product_votes for every affected product and the
 *   search reindex is queued), helpful votes (reviews.helpful_count recomputed), bookmarks, review reports filed by the
 *   user, notifications, notification preferences and dedupe keys, profile, roles, submissions (existing behaviour).
 * DETACHED by the foreign keys (set null): products.owner_id / submitted_by, hidden_by, owner_responder_id, audit actors.
 *
 * Lock order matches the review writers: product rows (ascending id) first, then review rows.
 */
class DeleteUserAccount
{
    public function handle(User $user): void
    {
        $id = $user->getKey();

        DB::transaction(function () use ($user, $id) {
            $votedProducts = DB::table('product_votes')->where('user_id', $id)->pluck('product_id')->all();
            $reviewedProducts = DB::table('reviews')->where('user_id', $id)->pluck('product_id')->all();
            $locked = array_values(array_unique([...$votedProducts, ...$reviewedProducts]));
            sort($locked);
            if ($locked !== []) {
                DB::select('select id from products where id in ('.implode(',', array_fill(0, count($locked), '?')).') order by id for update', $locked);
            }

            // Product votes: delete, then recompute the counter from the source of truth for the affected products.
            if ($votedProducts !== []) {
                DB::table('product_votes')->where('user_id', $id)->delete();
                DB::table('products')->whereIn('id', $votedProducts)->update([
                    'votes_count' => DB::raw('(select count(*) from product_votes where product_id = products.id)'),
                ]);
                foreach ($votedProducts as $productId) {
                    ReindexProductVotes::schedule((int) $productId);
                }
            }

            // Helpful votes on other people's reviews.
            $helpedReviews = DB::table('review_votes')->where('user_id', $id)->pluck('review_id')->all();
            if ($helpedReviews !== []) {
                DB::table('review_votes')->where('user_id', $id)->delete();
                DB::table('reviews')->whereIn('id', $helpedReviews)->update([
                    'helpful_count' => DB::raw('(select count(*) from review_votes where review_id = reviews.id)'),
                ]);
            }

            // Reviews are anonymised, not deleted (rating, title, body stay).
            DB::table('reviews')->where('user_id', $id)->update(['user_id' => null]);

            DB::table('bookmarks')->where('user_id', $id)->delete();
            DB::table('review_reports')->where('user_id', $id)->delete();
            DB::table('notifications')->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $id)->delete();

            $user->delete(); // cascades profile, roles, preferences, dedupe keys, submissions, abuse flags
        });
    }
}
