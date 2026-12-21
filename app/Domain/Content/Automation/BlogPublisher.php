<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Jobs\PublishBlogArticleJob;
use App\Domain\Content\Jobs\RefreshBlogSitemapJob;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogPost;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Moves posts from "scheduled" to "published", for automated and hand-written posts alike. */
class BlogPublisher
{
    /**
     * Queue every due post. After downtime several automated articles can be overdue at once: the first goes out now
     * and the others follow at intervals, instead of all together.
     */
    public function dispatchDue(): int
    {
        $due = BlogPost::query()->where('status', 'scheduled')->whereNotNull('published_at')->where('published_at', '<=', now())->orderBy('published_at')->orderBy('id')->get();
        $late = $due->filter(fn (BlogPost $p) => $p->generation_schedule_id !== null && $this->isLate($p))->values()->slice(1);
        foreach ($late as $position => $post) {
            $at = now()->addMinutes($position * (int) config('blog.engine.publish_gap_minutes'));
            $post->update(['published_at' => $at]);
            BlogGenerationLog::write('spaced', 'Overdue after downtime; publication moved to '.$at->toDateTimeString().' UTC.', context: ['post_id' => $post->id]);
        }
        $now = $due->whereNotIn('id', $late->pluck('id'));
        $now->each(fn (BlogPost $p) => PublishBlogArticleJob::dispatch($p->id));

        return $now->count();
    }

    public function publishIfDue(int $postId): bool
    {
        $post = DB::transaction(function () use ($postId) {
            $post = BlogPost::query()->lockForUpdate()->find($postId);
            if ($post === null || $post->status !== 'scheduled' || $post->published_at === null || $post->published_at->isFuture()) {
                return null; // published already, rescheduled, unscheduled or deleted
            }
            // Saved through the model: the sitemap and the calendar follow its events.
            $post->update(['status' => 'published', 'published_at' => $this->isLate($post) ? now() : $post->published_at]);

            return $post;
        });
        if ($post === null) {
            return false;
        }
        BlogGenerationLog::write('published', "Published: {$post->title}", schedule: $post->schedule, context: ['post_id' => $post->id, 'slug' => $post->slug]);
        RefreshBlogSitemapJob::dispatch();

        return true;
    }

    private function isLate(BlogPost $post): bool
    {
        return $post->published_at->lt(now()->subMinutes((int) config('blog.engine.grace_minutes')));
    }

    /** An editor's yes. Goes out at $at, else at its planned time when that is still ahead, else right away. */
    public function approve(BlogPost $post, User $user, ?CarbonInterface $at = null): BlogPost
    {
        $planned = $post->schedule?->publish_at;
        $at ??= $planned?->isFuture() ? $planned : now();
        $approved = DB::transaction(function () use ($post, $user, $at) {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);
            if (in_array($post->status, ['review', 'draft', 'scheduled'], true)) {
                $post->update(['status' => 'scheduled', 'published_at' => $at, 'approved_at' => now(), 'approved_by' => $user->id]);
            }

            return $post;
        });
        BlogGenerationLog::write('approved', 'Approved for publication.', schedule: $approved->schedule, context: ['post_id' => $approved->id, 'user_id' => $user->id]);
        if ($approved->status === 'scheduled' && ! $approved->published_at->isFuture()) {
            PublishBlogArticleJob::dispatch($approved->id);
        }

        return $approved;
    }
}
