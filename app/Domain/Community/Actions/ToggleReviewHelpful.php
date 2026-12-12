<?php

namespace App\Domain\Community\Actions;

use App\Domain\Community\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Idempotent helpful-vote setter; same ON CONFLICT pattern as ToggleProductVote. Returns [voted, count]. */
class ToggleReviewHelpful
{
    /** @return array{voted: bool, count: int} */
    public function handle(User $user, Review $review, bool $voted = true): array
    {
        return DB::transaction(function () use ($user, $review, $voted) {
            if ($voted) {
                $changed = DB::affectingStatement(
                    'insert into review_votes (review_id, user_id, created_at) values (?, ?, ?) on conflict (review_id, user_id) do nothing',
                    [$review->id, $user->id, now()],
                ) === 1;
            } else {
                $changed = DB::table('review_votes')->where('review_id', $review->id)->where('user_id', $user->id)->delete() === 1;
            }

            $delta = $voted ? '+ 1' : '- 1';
            $count = $changed
                ? (int) DB::scalar("update reviews set helpful_count = greatest(helpful_count {$delta}, 0) where id = ? returning helpful_count", [$review->id])
                : (int) DB::table('reviews')->where('id', $review->id)->value('helpful_count');

            return ['voted' => $voted, 'count' => $count];
        });
    }
}
