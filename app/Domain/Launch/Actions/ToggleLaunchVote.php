<?php

namespace App\Domain\Launch\Actions;

use App\Domain\Community\Data\VoteState;
use App\Domain\Launch\Models\Launch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent launch vote setter. Uses launch_votes (completely separate from product_votes)
 * and updates launches.votes_count only when a row actually changed, inside one transaction.
 */
final class ToggleLaunchVote
{
    public function handle(User $user, Launch $launch, bool $voted = true): VoteState
    {
        return DB::transaction(function () use ($user, $launch, $voted) {
            if ($voted) {
                $changed = DB::affectingStatement(
                    'insert into launch_votes (user_id, launch_id, created_at) values (?, ?, ?) on conflict (user_id, launch_id) do nothing',
                    [$user->getKey(), $launch->getKey(), now()],
                ) === 1;
                $delta = '+ 1';
            } else {
                $changed = DB::table('launch_votes')
                    ->where('user_id', $user->getKey())
                    ->where('launch_id', $launch->getKey())
                    ->delete() === 1;
                $delta = '- 1';
            }

            if ($changed) {
                $count = (int) DB::scalar(
                    "update launches set votes_count = greatest(votes_count {$delta}, 0) where id = ? returning votes_count",
                    [$launch->getKey()],
                );
            } else {
                $count = (int) DB::table('launches')->where('id', $launch->getKey())->value('votes_count');
            }

            return new VoteState($voted, $count, $changed);
        });
    }
}
