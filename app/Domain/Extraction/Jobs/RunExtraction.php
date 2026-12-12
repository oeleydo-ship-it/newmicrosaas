<?php

namespace App\Domain\Extraction\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Dispatch target of CreateSubmission (dispatched afterCommit, one per submission).
 *
 * TASK 9 REPLACES THE BODY OF handle(). Until the extraction pipeline exists this job deliberately does nothing
 * except log: the submission stays `queued` (an honest state) instead of failing. Task 9 must, inside handle():
 * acquire ExtractionConcurrency (and `$this->release(30)` when the cap is hit), mark extraction_jobs processing,
 * run SafeFetcher + extraction, and move the submission to ready/failed.
 *
 * Unique per submission so a double dispatch cannot run the same extraction twice.
 */
class RunExtraction implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public int $timeout = 120;

    public function __construct(public readonly int $submissionId) {}

    public function uniqueId(): string
    {
        return (string) $this->submissionId;
    }

    public function handle(): void
    {
        Log::info('Extraction pipeline is not installed yet; submission left queued.', ['submission_id' => $this->submissionId]);
    }
}
