<?php

namespace App\Domain\Submission\Actions;

use App\Domain\Extraction\Jobs\RunExtraction;
use App\Domain\Extraction\Services\FailureMessages;
use App\Domain\Submission\DuplicateDetector;
use App\Domain\Submission\DuplicateListing;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use App\Support\Security\UnsafeUrlException;
use App\Support\Security\UrlNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * failed -> queued, then RunExtraction again. Only for failures where a retry can help (FailureMessages::RETRYABLE).
 *
 * Idempotent: the submission row is locked, so a double click runs this twice in sequence; the second sees `queued`
 * (not `failed`) and returns the current state without creating another job or dispatching again.
 * A retry costs the same as a new submission: it needs a free active slot and counts against the per-user daily cap.
 *
 * @throws ValidationException not retryable / caps
 * @throws DuplicateListing the website got a listing in the meantime
 */
class RetrySubmission
{
    public function __construct(private readonly DuplicateDetector $duplicates, private readonly UrlNormalizer $normalizer) {}

    public function handle(User $user, Submission $submission): Submission
    {
        try {
            return DB::transaction(function () use ($user, $submission) {
                // Serialize this user's submissions/retries so the caps cannot be raced past (same lock as CreateSubmission).
                User::query()->whereKey($user->id)->lockForUpdate()->first();
                $locked = Submission::query()->lockForUpdate()->findOrFail($submission->id);

                if ($locked->status !== SubmissionStatus::Failed) {
                    return $locked; // already retried (double click) or in another state: nothing to do
                }
                if (! FailureMessages::isRetryable($locked->failure_reason)) {
                    throw ValidationException::withMessages(['retry' => "This submission can't be retried. Please check the address and submit it again."]);
                }

                try {
                    $normalized = $this->normalizer->normalize($locked->normalized_url);
                } catch (UnsafeUrlException $e) {
                    throw ValidationException::withMessages(['retry' => $e->publicMessage()]);
                }
                if ($product = $this->duplicates->find($normalized)) {
                    throw new DuplicateListing($product);
                }

                $this->enforceLimits($user);

                $locked->forceFill(['status' => SubmissionStatus::Queued, 'failure_reason' => null])->save();
                $locked->extractionJobs()->create(['stage' => 'queued', 'status' => 'queued']);
                RunExtraction::dispatch($locked->id)->afterCommit();

                return $locked;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['retry' => 'You already have an active submission for this website.']);
        }
    }

    private function enforceLimits(User $user): void
    {
        $active = Submission::where('user_id', $user->id)->whereIn('status', SubmissionStatus::ACTIVE)->count();
        if ($active >= (int) config('submission.max_active_per_user', 3)) {
            throw ValidationException::withMessages(['retry' => 'You already have the maximum number of submissions in progress. Finish or cancel one first.']);
        }

        // Every submission AND every retry creates one extraction job: that is the unit the daily cap counts.
        $today = DB::table('extraction_jobs')
            ->join('submissions', 'submissions.id', '=', 'extraction_jobs.submission_id')
            ->where('submissions.user_id', $user->id)
            ->where('extraction_jobs.created_at', '>=', now()->subDay())
            ->count();
        if ($today >= (int) config('submission.max_per_day', 25)) {
            throw ValidationException::withMessages(['retry' => "You've reached the daily limit. Please try again tomorrow."]);
        }
    }
}
