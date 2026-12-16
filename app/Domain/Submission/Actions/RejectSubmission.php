<?php

namespace App\Domain\Submission\Actions;

use App\Domain\Community\Services\Notifier;
use App\Domain\Catalog\Actions\RejectProduct;
use App\Domain\Catalog\Models\Product;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\ModerationOutcome;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use App\Notifications\ProductRejected;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** submitted -> rejected with a reason (stored, shown to the submitter) and ONE ProductRejected notification. Idempotent like ApproveSubmission. */
class RejectSubmission
{
    public function __construct(private readonly RejectProduct $reject) {}

    /** @throws AuthorizationException own submission  @throws ValidationException not awaiting review / no reason */
    public function handle(User $actor, Submission $submission, string $reason): ModerationOutcome
    {
        return DB::transaction(function () use ($actor, $submission, $reason) {
            $locked = Submission::query()->lockForUpdate()->findOrFail($submission->id);
            if ($locked->user_id === $actor->id && ! $actor->hasRole(\App\Domain\Identity\Models\Role::SUPER_ADMIN)) {
                throw new AuthorizationException("You can't moderate your own submission.");
            }

            if ($locked->status === SubmissionStatus::Rejected && $locked->product_id !== null) {
                return new ModerationOutcome(Product::withTrashed()->findOrFail($locked->product_id), false);
            }
            if ($locked->status !== SubmissionStatus::Submitted || $locked->product_id === null) {
                throw ValidationException::withMessages(['status' => 'This submission is not waiting for review.']);
            }

            $product = $this->reject->handle($actor, Product::query()->findOrFail($locked->product_id), $reason);

            $locked->forceFill([
                'status' => SubmissionStatus::Rejected, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'rejection_reason' => trim($reason),
            ])->save();

            Notifier::send($locked->user, new ProductRejected($locked->id, $product->name, trim($reason)), 'submission:'.$locked->id);

            return new ModerationOutcome($product, true);
        });
    }
}
