<?php

namespace App\Domain\Submission\Actions;

use App\Domain\Extraction\Jobs\RunExtraction;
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
 * Validates and records a submission. Never fetches the URL (SafeFetcher runs inside the queued job).
 *
 * Order: normalize -> duplicate listing -> the user's own active submission (idempotent) -> per-user caps -> create.
 *
 * @throws ValidationException   unsafe URL (generic public message only) or a per-user cap
 * @throws DuplicateListing      a product already owns this website; nothing is created
 */
class CreateSubmission
{
    public function __construct(
        private readonly DuplicateDetector $duplicates,
        private readonly UrlNormalizer $normalizer,
    ) {}

    public function handle(User $user, string $url): Submission
    {
        try {
            $normalized = $this->normalizer->normalize(trim($url));
        } catch (UnsafeUrlException $e) {
            throw ValidationException::withMessages(['url' => $e->publicMessage()]);
        }

        if ($product = $this->duplicates->find($normalized)) {
            throw new DuplicateListing($product);
        }

        if ($existing = $this->findActive($user, $normalized->canonical)) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($user, $url, $normalized) {
                // Serialize this user's submissions so the caps below cannot be raced past.
                User::query()->whereKey($user->id)->lockForUpdate()->first();
                $this->enforceLimits($user);

                $submission = Submission::create([
                    'user_id' => $user->id,
                    'submitted_url' => trim($url),
                    'normalized_url' => $normalized->canonical,
                    'domain' => $normalized->domain,
                    'status' => SubmissionStatus::Queued,
                    'attempts' => 0,
                ]);
                $submission->extractionJobs()->create(['stage' => 'queued', 'status' => 'queued']);

                RunExtraction::dispatch($submission->id)->afterCommit();

                return $submission;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Lost a race with our own concurrent request: the partial unique index kept it to one.
            return $this->findActive($user, $normalized->canonical) ?? throw $e;
        }
    }

    protected function findActive(User $user, string $normalizedUrl): ?Submission
    {
        return Submission::query()
            ->where('user_id', $user->id)
            ->where('normalized_url', $normalizedUrl)
            ->whereIn('status', SubmissionStatus::ACTIVE)
            ->first();
    }

    private function enforceLimits(User $user): void
    {
        $active = Submission::where('user_id', $user->id)->whereIn('status', SubmissionStatus::ACTIVE)->count();
        if ($active >= (int) config('submission.max_active_per_user', 3)) {
            throw ValidationException::withMessages([
                'url' => 'You already have the maximum number of submissions in progress. Finish or cancel one first.',
            ]);
        }

        $today = Submission::where('user_id', $user->id)->where('created_at', '>=', now()->subDay())->count();
        if ($today >= (int) config('submission.max_per_day', 25)) {
            throw ValidationException::withMessages([
                'url' => "You've reached the daily submission limit. Please try again tomorrow.",
            ]);
        }
    }
}
