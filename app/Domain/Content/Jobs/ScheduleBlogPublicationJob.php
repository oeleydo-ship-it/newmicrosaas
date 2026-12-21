<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Automation\Ai\RunStopped;
use App\Domain\Content\Automation\SlotPlanner;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogPost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Decides what happens to a finished article: review queue, publish now, or publish at its time. */
class ScheduleBlogPublicationJob extends BlogPipelineJob
{
    public const STAGE = 'schedule';

    protected function work(BlogGenerationRun $run): ?string
    {
        $schedule = $run->schedule()->first() ?? throw new RunStopped;
        $planner = app(SlotPlanner::class);

        $post = DB::transaction(function () use ($run, $schedule, $planner) {
            $settings = BlogAutomationSettings::locked(); // two articles must not pick the same free time
            $post = BlogPost::query()->lockForUpdate()->find($run->blog_post_id) ?? throw new RunStopped;
            if ($post->status !== 'draft') {
                return $post; // an editor was faster
            }
            $mode = $schedule->option('mode', $settings->mode);
            if (! ($post->validation['passed'] ?? false) || $mode === BlogAutomationSettings::MANUAL) {
                $post->update(['status' => 'review', 'published_at' => null]);
            } elseif ($mode === BlogAutomationSettings::IMMEDIATE) {
                $post->update(['status' => 'scheduled', 'published_at' => now()]);
            } else {
                $at = match (true) {
                    $schedule->publish_at === null => $planner->nextPublishTime($settings),
                    $schedule->publish_at->isFuture() => CarbonImmutable::instance($schedule->publish_at),
                    default => $planner->afterMissedTime($post->id),
                };
                $post->update(['status' => 'scheduled', 'published_at' => $at]);
            }

            return $post;
        });

        BlogGenerationLog::write($post->status, match ($post->status) {
            'review' => 'Waiting for approval.', 'scheduled' => 'Publication set for '.$post->published_at?->copy()->setTimezone($schedule->timezone)->format('Y-m-d H:i T').'.', default => 'Article is '.$post->status.'.'
        }, $run);
        if ($post->status === 'scheduled' && $post->published_at->lessThanOrEqualTo(now())) {
            PublishBlogArticleJob::dispatch($post->id);
        }

        return null;
    }
}
