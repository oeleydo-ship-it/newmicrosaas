<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Automation\Ai\AiGateway;
use App\Domain\Content\Automation\Ai\BudgetLedger;
use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Jobs;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\BlogTopic;
use App\Domain\Forum\Jobs\WriteForumThreadJob;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Starts, moves on, ends and restarts generation runs. All decisions are made under the settings row lock. */
class GenerationRuns
{
    public const STARTED = 'started';

    /** Why an article cannot start right now; it keeps waiting. */
    public const REASONS = [
        'busy' => 'Waiting for a running generation to finish.',
        'daily_limit' => 'The daily article limit is reached.',
        'monthly_limit' => 'The monthly article limit is reached.',
        'budget' => 'The monthly AI budget is used up.',
        'no_topic' => 'There is no topic in the backlog. New ones are being looked for.',
        'not_configured' => 'No API key is set for the chosen AI provider.',
        'unavailable' => 'This entry is already being generated or is finished.',
    ];

    private const JOBS = [
        'discover' => Jobs\DiscoverBlogTopicsJob::class, 'section' => Jobs\RegenerateBlogSectionJob::class,
        'generate' => Jobs\GenerateBlogArticleJob::class, 'seo' => Jobs\OptimizeBlogSEOJob::class, 'image' => Jobs\GenerateFeaturedImageJob::class,
        'validate' => Jobs\ValidateBlogContentJob::class, 'schedule' => Jobs\ScheduleBlogPublicationJob::class,
        'forum' => WriteForumThreadJob::class,
    ];

    public function __construct(private readonly TopicBacklog $topics) {}

    /** @return string STARTED or a key of REASONS */
    public function start(BlogGenerationSchedule $entry): string
    {
        $run = DB::transaction(function () use ($entry): BlogGenerationRun|string {
            $settings = BlogAutomationSettings::locked();
            $schedule = BlogGenerationSchedule::query()->lockForUpdate()->find($entry->id);
            if ($schedule === null || ! in_array($schedule->status, [BlogScheduleStatus::Planned, BlogScheduleStatus::Failed, BlogScheduleStatus::Missed, BlogScheduleStatus::Cancelled], true)
                || $schedule->runs()->active()->exists()) {
                return 'unavailable';
            }
            if ($reason = $this->blocked($settings, $schedule->runs_count > 0)) {
                return $reason;
            }
            if ($schedule->blog_topic_id === null) {
                $topic = $this->topics->take();
                if ($topic === null) {
                    return 'no_topic';
                }
                $schedule->blog_topic_id = $topic->id;
            } else {
                BlogTopic::query()->whereKey($schedule->blog_topic_id)->update(['status' => 'in_use']);
            }

            // Continue a failed attempt where it stopped, as long as its draft still exists.
            $last = $schedule->runs()->latest('id')->first();
            $post = $schedule->post()->first();
            $resume = $last !== null && ($last->stage === 'generate' || $post !== null);
            $run = $schedule->runs()->create([
                'kind' => 'article', 'attempt' => $schedule->runs_count + 1, 'status' => 'queued', 'stage' => $resume ? $last->stage : 'generate',
                'state' => $resume ? array_diff_key($last->state ?? [], ['failures' => 1]) : [], 'blog_post_id' => $resume ? $post?->id : null,
                'provider' => $settings->provider, 'model' => $settings->modelName(), 'requested_by' => $schedule->requested_by,
            ]);
            $schedule->fill(['status' => BlogScheduleStatus::Queued, 'runs_count' => $schedule->runs_count + 1, 'due_seen_at' => $schedule->due_seen_at ?? now(),
                'error_code' => null, 'error_message' => null, 'error_retryable' => false, 'failed_at' => null])->save();

            return $run;
        });
        if (is_string($run)) {
            return $run;
        }
        BlogGenerationLog::write('queued', $run->attempt > 1 ? "Attempt {$run->attempt} queued." : 'Article queued.', $run);
        $this->dispatch($run);

        return self::STARTED;
    }

    private function blocked(BlogAutomationSettings $settings, bool $isRetry): ?string
    {
        if (AiGateway::apiKey($settings->provider) === '') {
            return 'not_configured';
        }
        if (BlogGenerationRun::query()->active()->where('kind', 'article')->count() >= $settings->max_concurrent) {
            return 'busy';
        }
        if ($settings->monthly_budget_micros !== null && BudgetLedger::spent($settings) >= $settings->monthly_budget_micros) {
            return 'budget';
        }
        if (! $isRetry) {
            $now = CarbonImmutable::now($settings->timezone);
            $started = fn (CarbonImmutable $since) => BlogGenerationRun::query()->where(['kind' => 'article', 'attempt' => 1])->where('created_at', '>=', $since->utc())->count();
            if ($started($now->startOfDay()) >= $settings->daily_article_limit) {
                return 'daily_limit';
            }
            if ($started($now->startOfMonth()) >= $settings->monthly_article_limit) {
                return 'monthly_limit';
            }
        }

        return null;
    }

    /** @return BlogGenerationRun|null null when a discovery is already running or no provider is configured */
    public function startDiscovery(?User $user = null): ?BlogGenerationRun
    {
        $settings = BlogAutomationSettings::current();
        if (AiGateway::apiKey($settings->provider) === '') {
            return null;
        }

        return $this->single(['kind' => 'discovery', 'stage' => 'discover', 'requested_by' => $user?->id], $settings, function () use ($settings) {
            $settings->update(['last_discovery_at' => now()]);
        });
    }

    public function startSection(BlogPost $post, int $index, string $instructions, User $user): ?BlogGenerationRun
    {
        return $this->single([
            'kind' => 'section', 'stage' => 'section', 'blog_post_id' => $post->id, 'requested_by' => $user->id,
            'state' => ['section' => $index, 'instructions' => $instructions, 'hash' => sha1($post->content)],
        ], BlogAutomationSettings::current());
    }

    /** @return BlogGenerationRun|null null when a thread is already being written or no provider is configured */
    public function startForumThread(User $author, ?User $requestedBy = null): ?BlogGenerationRun
    {
        $settings = BlogAutomationSettings::current();
        if (AiGateway::apiKey($settings->provider) === '') {
            return null;
        }

        return $this->single(['kind' => 'forum', 'stage' => 'forum', 'requested_by' => $requestedBy?->id, 'state' => ['author_id' => $author->id]], $settings);
    }

    private function single(array $attributes, BlogAutomationSettings $settings, ?callable $also = null): ?BlogGenerationRun
    {
        try {
            $run = DB::transaction(function () use ($attributes, $settings, $also) {
                $run = BlogGenerationRun::query()->create($attributes + ['status' => 'queued', 'provider' => $settings->provider, 'model' => $settings->modelName(), 'state' => []]);
                $also && $also();

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            return null; // the database allows one at a time
        }
        $this->dispatch($run);

        return $run;
    }

    /** Queue the job for the stage the run is in. A duplicate job finds the run locked or moved on, and does nothing. */
    public function dispatch(BlogGenerationRun $run): void
    {
        dispatch(new (self::JOBS[$run->stage])($run->id));
    }

    public function finish(BlogGenerationRun $run): void
    {
        $done = BlogGenerationRun::query()->whereKey($run->id)->active()->update(['status' => 'succeeded', 'finished_at' => now(), 'heartbeat_at' => now(), 'next_attempt_at' => null, 'error_code' => null, 'error_message' => null, 'updated_at' => now()]);
        if ($done) {
            if ($run->kind === 'article') {
                BlogAutomationSettings::query()->update(['last_success_at' => now()]);
            }
            BlogGenerationLog::write('succeeded', match ($run->kind) {
                'discovery' => 'Topic search finished.', 'section' => 'Section rewritten.', 'forum' => 'Forum thread finished.', default => 'Article finished.'
            }, $run);
        }
    }

    public function fail(BlogGenerationRun $run, string $code, string $message, bool $retryable): void
    {
        $failed = DB::transaction(function () use ($run, $code, $message, $retryable) {
            $done = BlogGenerationRun::query()->whereKey($run->id)->active()->update(['status' => 'failed', 'error_code' => $code, 'error_message' => $message, 'finished_at' => now(), 'next_attempt_at' => null, 'updated_at' => now()]);
            if ($done && $run->blog_generation_schedule_id !== null) {
                BlogGenerationSchedule::query()->whereKey($run->blog_generation_schedule_id)->whereIn('status', BlogScheduleStatus::inProgress())->update([
                    'status' => BlogScheduleStatus::Failed, 'error_code' => $code, 'error_message' => $message, 'error_retryable' => $retryable, 'failed_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $done > 0;
        });
        if ($failed) {
            BlogGenerationLog::write('failed', $message, $run, context: ['code' => $code, 'retryable' => $retryable], level: 'error');
        }
    }

    /** Stop an entry. A running job notices before its next AI call. An unfinished draft stays as a draft. */
    public function cancel(BlogGenerationSchedule $entry, string $message = 'Cancelled by an admin.'): bool
    {
        $cancelled = DB::transaction(function () use ($entry, $message) {
            $schedule = BlogGenerationSchedule::query()->lockForUpdate()->find($entry->id);
            if ($schedule === null || ! in_array($schedule->status->value, ['planned', 'failed', 'missed', ...BlogScheduleStatus::inProgress()], true)) {
                return false;
            }
            $schedule->runs()->active()->update(['status' => 'cancelled', 'finished_at' => now(), 'updated_at' => now()]);
            if ($schedule->blog_topic_id !== null && ! $schedule->post()->exists()) {
                BlogTopic::query()->whereKey($schedule->blog_topic_id)->where('status', 'in_use')->update(['status' => 'backlog']);
                $schedule->blog_topic_id = null; // free for another entry
            }
            $schedule->fill(['status' => BlogScheduleStatus::Cancelled, 'error_message' => $message, 'is_customized' => true])->save();

            return true;
        });
        if ($cancelled) {
            BlogGenerationLog::write('cancelled', $message, schedule: $entry);
        }

        return $cancelled;
    }
}
