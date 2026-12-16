<?php

namespace App\Domain\Forum\Actions;

use App\Domain\Forum\Models\ForumComment;
use App\Domain\Forum\Models\ForumCommentVote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class VoteForumComment
{
    /**
     * Cast (+1 / -1) or clear (0) a vote on a forum comment atomically.
     *
     * @return array{vote: int, score: int}
     */
    public function handle(User $user, ForumComment $comment, int $value): array
    {
        $value = match (true) {
            $value > 0 => 1,
            $value < 0 => -1,
            default => 0,
        };

        return DB::transaction(function () use ($user, $comment, $value) {
            $lockedComment = ForumComment::query()->whereKey($comment->id)->lockForUpdate()->firstOrFail();

            $existing = ForumCommentVote::query()
                ->where('comment_id', $lockedComment->id)
                ->where('user_id', $user->id)
                ->first();

            $previous = $existing?->value ?? 0;
            $delta = $value - $previous;

            if ($value === 0) {
                $existing?->delete();
            } elseif ($existing) {
                $existing->update(['value' => $value]);
            } else {
                ForumCommentVote::create([
                    'comment_id' => $lockedComment->id,
                    'user_id' => $user->id,
                    'value' => $value,
                ]);
            }

            if ($delta !== 0) {
                $lockedComment->increment('score', $delta);
                $lockedComment->refresh();
            }

            return [
                'vote' => $value,
                'score' => (int) $lockedComment->score,
            ];
        });
    }
}
