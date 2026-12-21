<?php

namespace App\Domain\Content\Jobs;

use App\Domain\Content\Automation\Ai\AiException;
use App\Domain\Content\Automation\Ai\RunStopped;
use App\Domain\Content\Automation\GenerationRuns;
use App\Domain\Content\Enums\BlogScheduleStatus;
use App\Domain\Content\Models\BlogGenerationLog;
use App\Domain\Content\Models\BlogGenerationRun;
use App\Domain\Content\Models\BlogGenerationSchedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * One stage of a generation run.
 *
 * Safe to deliver twice: a cache lock allows one worker per run, and a job whose stage has passed does nothing. Work is
 * saved in the run as it is done, so a retry, a restart or a recovery continues instead of paying for the same text again.
 */
abstract class BlogPipelineJob implements ShouldQueue
{
    use Queueable;

    /** Stage of the run this job performs, also its key in config('blog.jobs'). */
    public const STAGE = '';

    public int $tries;

    public int $maxExceptions;

    public int $timeout;

    public function __construct(public int $runId)
    {
        $config = config('blog.jobs.'.static::STAGE);
        $this->maxExceptions = $config['tries'];
        $this->tries = $config['tries'] + 5; // deliveries that only find the run locked do not use up real attempts
        $this->timeout = $config['timeout'];
        $this->onConnection(config('blog.queue.connection'))->onQueue($config['queue']);
    }

    /** @return string|null the next stage, this stage again to continue in a fresh job, or null when the run is complete */
    abstract protected function work(BlogGenerationRun $run): ?string;

    /** @return list<int> */
    public function backoff(): array
    {
        return config('blog.jobs.'.static::STAGE.'.backoff');
    }

    /** @return list<string> shown in Horizon */
    public function tags(): array
    {
        return ['blog', 'blog-run:'.$this->runId];
    }

    public function handle(GenerationRuns $runs): void
    {
        $lock = Cache::lock('blog:run:'.$this->runId, $this->timeout + 30);
        if (! $lock->get()) {
            $this->release(30);

            return;
        }
        try {
            $run = BlogGenerationRun::query()->find($this->runId);
            if ($run === null || ! $run->isActive() || $run->stage !== static::STAGE) {
                return;
            }
            $run->update(['status' => 'running', 'started_at' => $run->started_at ?? now(), 'heartbeat_at' => now(), 'next_attempt_at' => null, 'job_attempts' => $run->job_attempts + 1]);
            try {
                $next = $this->work($run);
            } catch (RunStopped) {
                return;
            } catch (AiException $e) {
                $next = $this->afterAiFailure($run, $e, $runs);
                if ($next === null) {
                    return;
                }
            } catch (Throwable $e) {
                // Laravel retries with backoff(); note when, so recovery does not take the run for a lost one.
                rescue(fn () => $run->update(['next_attempt_at' => now()->addSeconds($this->delay($this->attempts()))]), report: false);
                throw $e;
            }
            if ($next === null) {
                $runs->finish($run);

                return;
            }
            if (BlogGenerationRun::query()->whereKey($run->id)->active()->update(['stage' => $next, 'heartbeat_at' => now(), 'updated_at' => now()]) === 0) {
                return; // cancelled meanwhile
            }
            $run->refresh();
        } finally {
            $lock->release();
        }
        $runs->dispatch($run);
    }

    /** Laravel's last word: attempts used up, or an unexpected error. */
    public function failed(?Throwable $e): void
    {
        $run = BlogGenerationRun::query()->find($this->runId);
        if ($run === null || ! $run->isActive() || $run->stage !== static::STAGE) {
            return;
        }
        $runs = app(GenerationRuns::class);
        $next = $this->giveUp($run, 'job_failed', 'Unexpected error ('.class_basename($e ?? 'unknown').'). Details are in the application log.', true, $runs);
        if ($next !== null) {
            $run->update(['stage' => $next, 'heartbeat_at' => now()]);
            $runs->dispatch($run);
        }
    }

    /** @return string|null a stage to go on with despite the failure; null when a retry is queued or the run has ended */
    private function afterAiFailure(BlogGenerationRun $run, AiException $e, GenerationRuns $runs): ?string
    {
        $failures = ($run->state['failures'] ?? []);
        $count = $failures[static::STAGE] = ($failures[static::STAGE] ?? 0) + 1;
        $run->remember(['failures' => $failures]);

        if ($e->isTransient && $count < $this->maxExceptions) {
            $delay = min(3600, max($this->delay($count), $e->retryAfter ?? 0));
            $run->update(['next_attempt_at' => now()->addSeconds($delay), 'error_code' => $e->reason, 'error_message' => $e->getMessage()]);
            BlogGenerationLog::write('retry', $e->getMessage()." Next try in {$delay} seconds.", $run, context: ['code' => $e->reason, 'failure' => $count], level: 'warning');
            $this->release($delay);

            return null;
        }
        $next = $this->giveUp($run, $e->reason, $e->getMessage(), $e->isTransient || $e->reason === 'budget', $runs);
        if ($next === null) {
            $this->fail($e); // visible among Horizon's failed jobs
        }

        return $next;
    }

    /** @return string|null stage to continue with when this one may be skipped */
    protected function giveUp(BlogGenerationRun $run, string $code, string $message, bool $retryable, GenerationRuns $runs): ?string
    {
        $runs->fail($run, $code, $message, $retryable);

        return null;
    }

    private function delay(int $failure): int
    {
        $steps = $this->backoff();

        return $steps[min(max($failure, 1), count($steps)) - 1];
    }

    protected function schedule(BlogGenerationRun $run, BlogScheduleStatus $status): BlogGenerationSchedule
    {
        $schedule = $run->schedule()->with('topic')->first() ?? throw new RunStopped;
        if ($schedule->status !== $status && in_array($schedule->status->value, BlogScheduleStatus::inProgress(), true)) {
            $schedule->update(['status' => $status]);
        }

        return $schedule;
    }
}
