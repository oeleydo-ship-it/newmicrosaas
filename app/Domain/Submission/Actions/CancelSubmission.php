<?php

namespace App\Domain\Submission\Actions;

use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * queued | processing | ready | failed -> cancelled. A running job notices at its next stage boundary (see
 * ExtractionPipeline::stage) and exits without writing results. Idempotent: cancelling a cancelled submission is a no-op.
 */
class CancelSubmission
{
    public const CANCELLABLE = [SubmissionStatus::Queued, SubmissionStatus::Processing, SubmissionStatus::Ready, SubmissionStatus::Failed];

    public function handle(Submission $submission): Submission
    {
        return DB::transaction(function () use ($submission) {
            $locked = Submission::query()->lockForUpdate()->findOrFail($submission->id);

            if ($locked->status === SubmissionStatus::Cancelled) {
                return $locked;
            }
            if (! in_array($locked->status, self::CANCELLABLE, true)) {
                throw ValidationException::withMessages(['cancel' => "This submission can't be cancelled any more."]);
            }

            $locked->forceFill(['status' => SubmissionStatus::Cancelled])->save();

            return $locked;
        });
    }
}
