<?php

namespace App\Domain\Content\Automation;

use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Models\BlogAutomationSettings;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogGenerationSchedule;
use App\Domain\Forum\Automation\ForumAutomation;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The heartbeat, run by the scheduler every minute (`blog:tick`). It keeps no memory of its own: every decision comes
 * from the database, so after a crash or a day of downtime the next tick simply carries on.
 */
class AutomationEngine
{
    public function __construct(
        private readonly GenerationRuns $runs,
        private readonly SlotPlanner $planner,
        private readonly BlogPublisher $publisher,
        private readonly TopicBacklog $topics,
        private readonly BlogAlerts $alerts,
        private readonly WorkerProbe $workers,
        private readonly ForumAutomation $forum,
    ) {}

    /** @return bool false when another tick is still running */
    public function tick(): bool
    {
        return (bool) Cache::lock('blog:tick', 300)->get(function () {
            $settings = BlogAutomationSettings::current();
            // One failing step must not keep the others from running.
            foreach ([
                'publish' => fn () => $this->publisher->dispatchDue(),
                'recover' => fn () => $this->recoverLostRuns(),
                'plan' => fn () => $settings->enabled && $this->planner->plan($settings),
                'missed' => fn () => $this->classifyDue($settings),
                'start' => fn () => $this->startDue($settings),
                'retry' => fn () => $this->retryFailed($settings),
                'topics' => fn () => $this->topUpTopics($settings),
                'forum' => fn () => $this->forum->tick(),
                'alerts' => fn () => $this->alerts->check($settings),
            ] as $step => $run) {
                try {
                    $run();
                } catch (Throwable $e) {
                    report($e);
                    BlogGenerationLog::write('tick_error', "Scheduler step \"{$step}\" failed.", context: ['error' => class_basename($e)], level: 'error');
                }
            }
            BlogAutomationSettings::query()->update(['last_tick_at' => now()]);

            return true;
        });
    }

    /** Runs whose worker died (restart, out of memory, power loss) are queued again and continue from their checkpoint. */
    private function recoverLostRuns(): void
    {
        $limit = now()->subMinutes((int) config('blog.engine.stale_minutes'));
        $lost = BlogGenerationRun::query()->active()->whereRaw('greatest(coalesce(heartbeat_at, created_at), coalesce(next_attempt_at, created_at)) < ?', [$limit])->get();
        if ($lost->isEmpty() || in_array($this->workers->check()['status'], ['stopped', 'paused'], true)) {
            return; // without workers the jobs are still waiting in Redis; there is nothing to repair
        }
        foreach ($lost as $run) {
            if ($run->recoveries >= (int) config('blog.engine.max_recoveries')) {
                $this->runs->fail($run, 'worker_lost', 'The worker stopped several times while producing this.', true);

                continue;
            }
            $run->update(['recoveries' => $run->recoveries + 1, 'heartbeat_at' => now(), 'next_attempt_at' => null]);
            BlogGenerationLog::write('recovered', 'The worker was lost; queued again from the last checkpoint.', $run, level: 'warning');
            $this->runs->dispatch($run);
        }
    }

    /** First look at every due automatic slot: on time, to be caught up, or missed for good. */
    private function classifyDue(BlogAutomationSettings $settings): void
    {
        $due = BlogGenerationSchedule::query()->where(['status' => BlogScheduleStatus::Planned->value, 'origin' => 'auto'])->where('generate_at', '<=', now());
        if (! $settings->enabled) {
            (clone $due)->update(['status' => BlogScheduleStatus::Missed, 'error_code' => 'paused', 'error_message' => 'Automation was switched off at this time.', 'updated_at' => now()]);

            return;
        }
        $oldest = now()->subHours($settings->catch_up_max_age_hours);
        // Newest first: if only some can be caught up, take the ones closest to now.
        foreach ((clone $due)->whereNull('due_seen_at')->orderByDesc('generate_at')->orderBy('slot_key')->get() as $slot) {
            $late = $slot->generate_at->lt(now()->subMinutes((int) config('blog.engine.grace_minutes')));
            $reason = match (true) {
                ! $late => null,
                ! $settings->catch_up_enabled => 'The server was down at this time and catching up is switched off.',
                $slot->generate_at->lt($oldest) => "The server was down at this time, more than {$settings->catch_up_max_age_hours} hours ago.",
                BlogGenerationSchedule::query()->where('is_catch_up', true)->where('due_seen_at', '>=', $oldest)->count() >= $settings->catch_up_max_articles => "The server was down at this time and the catch-up limit of {$settings->catch_up_max_articles} is reached.",
                default => null,
            };
            $slot->update($reason === null
                ? ['due_seen_at' => now(), 'is_catch_up' => $late]
                : ['due_seen_at' => now(), 'status' => BlogScheduleStatus::Missed, 'error_code' => 'downtime', 'error_message' => $reason]);
            if ($late) {
                BlogGenerationLog::write($reason === null ? 'catch_up' : 'missed', $reason ?? 'Missed while the server was down; catching up now.', schedule: $slot, level: 'warning');
            }
        }
        // Seen on time but blocked ever since (budget, limits, no topics): do not let a backlog build up.
        (clone $due)->where('due_seen_at', '<', $oldest)->update(['status' => BlogScheduleStatus::Missed, 'updated_at' => now()]);
    }

    private function startDue(BlogAutomationSettings $settings): void
    {
        // What a person asked for goes first, and also runs while automation is off.
        $due = BlogGenerationSchedule::query()->where('status', BlogScheduleStatus::Planned->value)->where('generate_at', '<=', now())
            ->when(! $settings->enabled, fn ($q) => $q->where('origin', '!=', 'auto'))
            ->orderByRaw("(origin = 'auto')")->orderBy('generate_at')->orderBy('slot_key')->limit(50)->get();
        foreach ($due as $slot) {
            $result = $this->runs->start($slot);
            if ($result === GenerationRuns::STARTED) {
                continue;
            }
            if ($result === 'no_topic') {
                $this->findTopicsNow();
            }
            if ($result !== 'unavailable') {
                BlogGenerationSchedule::query()->whereKey($slot->id)->where('status', BlogScheduleStatus::Planned->value)->update(['error_code' => $result, 'error_message' => GenerationRuns::REASONS[$result], 'updated_at' => now()]);
            }
            if (in_array($result, ['busy', 'budget', 'not_configured'], true)) {
                return; // the same answer for everything behind it
            }
        }
    }

    /** An article is waiting for a subject: search now, but not again and again after a failure. */
    private function findTopicsNow(): void
    {
        $failed = BlogGenerationRun::query()->where(['kind' => 'discovery', 'status' => 'failed'])->where('finished_at', '>', now()->subMinutes((int) config('blog.engine.retry_failed_after_minutes')))->exists();
        if (! $failed) {
            $this->runs->startDiscovery();
        }
    }

    /** A failure that may pass gets another run later, continuing where the last one stopped. */
    private function retryFailed(BlogAutomationSettings $settings): void
    {
        BlogGenerationSchedule::query()->where(['status' => BlogScheduleStatus::Failed->value, 'error_retryable' => true])
            ->where('failed_at', '<=', now()->subMinutes((int) config('blog.engine.retry_failed_after_minutes')))
            ->where('failed_at', '>=', now()->subHours((int) config('blog.engine.retry_failed_within_hours')))
            ->where('runs_count', '<', (int) config('blog.engine.max_runs_per_article'))
            ->when(! $settings->enabled, fn ($q) => $q->where('origin', '!=', 'auto'))
            ->orderBy('failed_at')->limit(5)->get()->each(fn (BlogGenerationSchedule $slot) => $this->runs->start($slot));
    }

    private function topUpTopics(BlogAutomationSettings $settings): void
    {
        $this->topics->expire();
        if (! $settings->enabled) {
            return;
        }
        $older = fn (string $key): bool => ! $settings->last_discovery_at?->gt(now()->subHours((int) config($key)));
        // An article about to be written should not rest on yesterday's news.
        $soon = fn (): bool => BlogGenerationSchedule::query()->where(['status' => BlogScheduleStatus::Planned->value, 'origin' => 'auto'])->whereBetween('generate_at', [now(), now()->addHour()])->exists();
        $news = $settings->trends_enabled && ($older('blog.trends.refresh_hours') || ($older('blog.trends.before_writing_hours') && $soon()));
        if ($news || ($older('blog.engine.discovery_cooldown_hours') && $this->topics->count() < (int) config('blog.engine.min_backlog'))) {
            $this->runs->startDiscovery();
        }
    }
}
