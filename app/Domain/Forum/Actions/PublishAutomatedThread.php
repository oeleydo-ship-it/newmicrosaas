<?php

namespace App\Domain\Forum\Actions;

use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumVote;
use App\Domain\Forum\Services\TrendingThreads;
use App\Models\User;
use App\Support\Seo\ShortSlug;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Posts a checked thread, exactly once per run. */
class PublishAutomatedThread
{
    /**
     * @param  array{topic_id: int, title: string, body: string, link_url: ?string}  $thread
     * @return ForumPost|null null when the run was cancelled meanwhile
     */
    public function handle(BlogGenerationRun $run, User $author, array $thread): ?ForumPost
    {
        $post = DB::transaction(function () use ($run, $author, $thread) {
            if (BlogGenerationRun::query()->active()->lockForUpdate()->find($run->id) === null) {
                return null;
            }
            $post = new ForumPost($thread + ['user_id' => $author->id, 'slug' => ShortSlug::random($thread['title'], 'post'), 'status_badges' => [], 'score' => 1]);
            $post->forceFill(['is_automated' => true])->save();
            // Like every post on the forum, it starts with its author's own vote.
            ForumVote::query()->create(['post_id' => $post->id, 'user_id' => $author->id, 'value' => 1]);
            $run->remember(['post_id' => $post->id]);

            return $post;
        });
        if ($post !== null) {
            Cache::forget('forum:topics:v1');
            TrendingThreads::forget();
            foreach (['hot', 'new', 'top'] as $sort) {
                Cache::forget('forum:feed:v2:all:'.$sort);
                Cache::forget('forum:feed:v2:'.$post->topic?->slug.':'.$sort);
            }
        }

        return $post;
    }
}
