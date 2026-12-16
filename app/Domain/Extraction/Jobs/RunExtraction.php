<?php

namespace App\Domain\Extraction\Jobs;

use App\Domain\Extraction\Exceptions\AiTransientException;
use App\Domain\Extraction\Exceptions\ExtractionException;
use App\Domain\Extraction\Exceptions\SubmissionCancelledException;
use App\Domain\Extraction\Models\ExtractionJob;
use App\Domain\Extraction\Services\ConcurrencyUnavailable;
use App\Domain\Extraction\Services\ExtractionConcurrency;
use App\Domain\Extraction\Services\ExtractionPipeline;
use App\Domain\Extraction\Services\FailureMessages;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Support\Security\FetchFailedException;
use App\Support\Security\UnsafeUrlException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs the extraction pipeline for one submission (see docs/EXTRACTION.md).
 *
 *  - Unique per submission id.
 *  - Takes a global ExtractionConcurrency slot; when none is free (or Redis is down) the job is released back to the
 *    queue for 30s WITHOUT touching the submission. Releases must not use up the real retries, so the queue limits
 *    this job by `retryUntil()` + `$maxExceptions` (real failures) instead of `$tries`.
 *  - Transient errors are retried by releasing with our own 30s/120s schedule keyed on real runs (see handleTransient);
 *    unexpected exceptions are rethrown and limited by `$maxExceptions`.
 *  - Terminal failures (unsafe URL, non-retryable fetch errors, invalid AI output, AI not configured) mark the
 *    submission failed and finish the job normally. failed() marks the submission failed after the last try.
 *  - Idempotent: a submission already ready/submitted/approved/rejected/cancelled is left alone.
 */
class RunExtraction implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Nominal number of real attempts (kept for documentation/tests; the enforced limits are $maxExceptions and retryUntil). */
    public int $tries = 3;

    /** Real (non-release) failures allowed before the job fails. */
    public int $maxExceptions = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    /**
     * Worst case: SafeFetcher 10s + screenshot service 30s + image budget 20s (+ encoding/storage) + AI 30s ~ 100s, plus
     * DB work and slack. Queue `retry_after` MUST stay above this (config/queue.php, 240s; asserted by a test).
     */
    public int $timeout = 180;

    /** Unique lock lifetime (seconds): longer than retryUntil so a hard-killed worker cannot hold it forever. */
    public int $uniqueFor = 10800;

    /** Submissions in these states are never re-processed. */
    private const SETTLED = ['ready', 'submitted', 'approved', 'rejected', 'cancelled'];

    public function __construct(public readonly int $submissionId) {}

    public function uniqueId(): string
    {
        return (string) $this->submissionId;
    }

    /** Upper bound for waiting on concurrency slots; generous but finite. */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(2);
    }

    public function handle(ExtractionConcurrency $concurrency, ExtractionPipeline $pipeline): void
    {
        // Refresh runtime AI & Screenshot API config from Super Admin platform_settings on every job run.
        app(\App\Domain\Admin\Services\RuntimeConfig::class)->apply();

        $submission = Submission::query()->find($this->submissionId);
        if ($submission === null || in_array($submission->status->value, self::SETTLED, true)) {
            return;
        }

        $held = false;
        try {
            try {
                $held = $concurrency->acquire($this->submissionId);
            } catch (ConcurrencyUnavailable) {
                $held = false;
            }
            if (! $held) {
                $this->release(30);

                return;
            }

            $this->process($submission, $pipeline);
        } finally {
            if ($held) {
                try {
                    $concurrency->release($this->submissionId);
                } catch (ConcurrencyUnavailable) {
                    // The lease expires on its own (submission.slot_ttl).
                }
            }
        }
    }

    private function process(Submission $submission, ExtractionPipeline $pipeline): void
    {
        // Atomic start: a submission cancelled between the check in handle() and here must stay cancelled.
        $started = Submission::query()->whereKey($submission->id)
            ->whereIn('status', [SubmissionStatus::Queued->value, SubmissionStatus::Processing->value])
            ->update(['status' => SubmissionStatus::Processing->value, 'failure_reason' => null, 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
        if ($started === 0) {
            return;
        }
        $submission->refresh();

        $job = $this->currentJob($submission);
        $job->forceFill([
            'status' => 'processing', 'stage' => 'validating', 'failed_stage' => null, 'attempts' => $job->attempts + 1,
            'started_at' => now(), 'finished_at' => null, 'error_code' => null, 'error_message' => null, 'screenshot_error' => null,
        ])->save();

        try {
            $pipeline->run($submission, $job);
        } catch (SubmissionCancelledException) {
            Log::info('Extraction stopped: the submission was cancelled.', ['submission_id' => $submission->id]);

            return;
        } catch (Throwable $e) {
            if ($this->isTransient($e)) {
                $this->handleTransient($submission, $job, $e);

                return;
            }
            if ($this->isTerminal($e)) {
                $this->markFailed($submission, $job, $e);

                return;
            }

            throw $e; // unexpected: let the queue retry; failed() records it if retries run out
        }
    }

    /**
     * Transient failure: retry on OUR schedule, counted per real run (extraction_jobs.attempts), so releases caused by a
     * saturated concurrency cap never advance the 30/120 backoff or use up retries. The last allowed run fails the job.
     */
    private function handleTransient(Submission $submission, ExtractionJob $job, Throwable $e): void
    {
        [$code] = FailureMessages::for($e);
        $runs = max(1, $job->attempts);
        Log::warning('Extraction hit a transient error.', ['submission_id' => $submission->id, 'reason' => $code, 'error' => $e::class, 'run' => $runs]);

        if ($runs >= $this->maxExceptions) {
            $this->markFailed($submission, $job, $e);
            $this->fail($e); // records it in failed_jobs and runs failed() (idempotent)

            return;
        }
        $job->forceFill(['status' => 'queued', 'error_code' => $code])->save();
        $this->release($this->backoff[$runs - 1] ?? end($this->backoff));
    }

    /** Called by the queue after the last failure (retries or timeout exhausted). */
    public function failed(?Throwable $e): void
    {
        $submission = Submission::query()->find($this->submissionId);
        // Already failed (e.g. handleTransient marked it before calling fail()): nothing more to record.
        if ($submission === null || $submission->status === SubmissionStatus::Failed || in_array($submission->status->value, self::SETTLED, true)) {
            return;
        }
        $this->markFailed($submission, $this->currentJob($submission), $e ?? new \RuntimeException('Extraction job failed.'));
    }

    private function markFailed(Submission $submission, ExtractionJob $job, Throwable $e): void
    {
        [$code, $message] = FailureMessages::for($e);
        // Never overwrite a cancellation the user made while the job was running.
        $updated = Submission::query()->whereKey($submission->id)->where('status', '!=', SubmissionStatus::Cancelled->value)
            ->update(['status' => SubmissionStatus::Failed->value, 'failure_reason' => $code, 'updated_at' => now()]);
        if ($updated === 0) {
            return;
        }
        $submission->refresh();
        $job->forceFill([
            'status' => 'failed', 'failed_stage' => in_array($job->stage, ['queued', 'done', 'failed'], true) ? $job->failed_stage : $job->stage, 'stage' => 'failed', 'error_code' => $code, 'error_message' => $message,
            'finished_at' => now(), 'duration_ms' => $job->started_at === null ? null : (int) max(0, $job->started_at->diffInMilliseconds(now(), true)),
        ])->save();
        Log::info('Extraction failed.', ['submission_id' => $submission->id, 'reason' => $code]);
    }

    private function currentJob(Submission $submission): ExtractionJob
    {
        $job = ExtractionJob::query()->where('submission_id', $submission->id)->latest('id')->first();
        if ($job === null || in_array($job->status, ['completed', 'failed'], true)) {
            $job = ExtractionJob::query()->create(['submission_id' => $submission->id, 'stage' => 'queued', 'status' => 'queued']);
        }

        return $job;
    }

    private function isTransient(Throwable $e): bool
    {
        if ($e instanceof AiTransientException) {
            return true;
        }

        return $e instanceof FetchFailedException
            && (in_array($e->reason, ['timeout', 'connect_failed', 'transport_error'], true) || ($e->reason === 'http_status' && ($e->status ?? 0) >= 500));
    }

    private function isTerminal(Throwable $e): bool
    {
        return $e instanceof UnsafeUrlException || $e instanceof FetchFailedException || $e instanceof ExtractionException;
    }
}
