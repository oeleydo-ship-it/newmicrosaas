<?php

namespace App\Domain\Forum\Actions;

use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumVote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class VoteForumPost
{
    /**
     * Cast (+1 / -1) or clear (0) a vote on a forum post atomically.
     *
     * @return array{vote: int, score: int}
     */
    public function handle(User $user, ForumPost $post, int $value): array
    {
        $value = match (true) {
            $value > 0 => 1,
            $value < 0 => -1,
            default => 0,
        };

        return DB::transaction(function () use ($user, $post, $value) {
            $lockedPost = ForumPost::query()->whereKey($post->id)->lockForUpdate()->firstOrFail();

            $existing = ForumVote::query()
                ->where('post_id', $lockedPost->id)
                ->where('user_id', $user->id)
                ->first();

            $previous = $existing?->value ?? 0;
            $delta = $value - $previous;

            if ($value === 0) {
                $existing?->delete();
            } elseif ($existing) {
                $existing->update(['value' => $value]);
            } else {
                ForumVote::create([
                    'post_id' => $lockedPost->id,
                    'user_id' => $user->id,
                    'value' => $value,
                ]);
            }

            if ($delta !== 0) {
                $lockedPost->increment('score', $delta);
                $lockedPost->refresh();
            }

            return [
                'vote' => $value,
                'score' => (int) $lockedPost->score,
            ];
        });
    }
}
