<?php

namespace App\Domain\Forum\Services;

use App\Domain\Admin\Services\Settings;
use App\Domain\Forum\Models\ForumPost;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Trending discussions" for the homepage: public forum threads ranked by recent activity.
 *
 * Eligible threads are visible (not hidden by moderation, not deleted), not locked (they can
 * still be joined) and were posted or replied to within the last WINDOW_DAYS days. The ranking
 * mirrors the forum's own "hot" sort, but the age is measured from the latest visible reply
 * instead of from posting, and replies count alongside votes:
 *
 *     (score + 2 × replies + 1) / (hours since last activity + 2) ^ 1.5
 */
class TrendingThreads
{
    public const CACHE_KEY = 'home:forum-trending:v1';

    public const WINDOW_DAYS = 14;

    public const LIMIT = 5;

    /**
     * Null when the forum is disabled (the widget is then hidden); [] when nothing is active (empty state).
     *
     * @return list<array{id:int,title:string,href:string,score:int,comments_count:int,topic:?array{name:string,slug:string},last_activity_at:string}>|null
     */
    public static function forHome(): ?array
    {
        // A disabled forum 404s for the public, so the homepage must not link into it either.
        if (! filter_var(app(Settings::class)->get('forum_enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        return Cache::remember(self::CACHE_KEY, 60, fn () => self::build());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Uncached; public so tests can exercise the ranking directly. */
    public static function build(int $limit = self::LIMIT): array
    {
        $lastReply = DB::table('forum_comments')
            ->selectRaw('MAX(forum_comments.created_at)')
            ->whereColumn('forum_comments.post_id', 'forum_posts.id')
            ->whereNull('forum_comments.hidden_at')
            ->whereNull('forum_comments.deleted_at');

        $activity = 'GREATEST(forum_posts.created_at, COALESCE(last_reply_at, forum_posts.created_at))';

        // The inner query applies the soft-delete scope; the outer one reads the derived table, which has no deleted_at.
        $rows = ForumPost::withoutGlobalScopes()
            ->fromSub(
                ForumPost::query()
                    ->select(['forum_posts.id', 'forum_posts.topic_id', 'forum_posts.title', 'forum_posts.slug', 'forum_posts.score', 'forum_posts.comments_count', 'forum_posts.created_at'])
                    ->selectSub($lastReply, 'last_reply_at')
                    ->whereNull('forum_posts.hidden_at')
                    ->where('forum_posts.is_locked', false),
                'forum_posts'
            )
            ->select('forum_posts.*')
            ->selectRaw("{$activity} as last_activity_at")
            ->whereRaw("{$activity} >= ?", [now()->subDays(self::WINDOW_DAYS)])
            ->orderByRaw("(GREATEST(score, 0) + 2 * comments_count + 1) / POWER(GREATEST(EXTRACT(EPOCH FROM (NOW() - {$activity})) / 3600.0, 0) + 2, 1.5) DESC")
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->with('topic:id,name,slug')
            ->limit($limit)
            ->get();

        return $rows->map(fn (ForumPost $post) => [
            'id' => (int) $post->id,
            'title' => (string) $post->title,
            'href' => '/forum/'.$post->slug,
            'score' => (int) $post->score,
            'comments_count' => (int) $post->comments_count,
            'topic' => $post->topic ? ['name' => $post->topic->name, 'slug' => $post->topic->slug] : null,
            'last_activity_at' => Carbon::parse($post->getRawOriginal('last_activity_at'))->toIso8601String(),
        ])->values()->all();
    }
}
