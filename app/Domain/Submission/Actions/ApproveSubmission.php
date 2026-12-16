<?php

namespace App\Domain\Submission\Actions;

use App\Domain\Community\Services\Notifier;
use App\Domain\Catalog\Actions\ApproveProduct;
use App\Domain\Catalog\Models\Product;
use App\Domain\Submission\Enums\SubmissionStatus;
use App\Domain\Submission\Jobs\PublishSubmissionAssets;
use App\Domain\Submission\ModerationOutcome;
use App\Domain\Submission\Models\Submission;
use App\Models\User;
use App\Notifications\ProductApproved;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The single approval path for submitted listings (the admin product list delegates here too): submitted -> approved,
 * product Pending -> Published (through ApproveProduct: status, published_at, AuditLog, home-feed flush, Scout indexing
 * after commit), the private images published, and ONE ProductApproved notification.
 *
 * Concurrency: the submission row is locked first, so two moderators (or a double click) are serialized; the second
 * sees `approved` and gets `applied = false`: no second notification, no second audit row.
 * A user can never approve their own submission, whatever their role (super admins included).
 */
class ApproveSubmission
{
    public function __construct(private readonly ApproveProduct $approve) {}

    /** @throws AuthorizationException own submission  @throws ValidationException not awaiting review */
    public function handle(User $actor, Submission $submission): ModerationOutcome
    {
        return DB::transaction(function () use ($actor, $submission) {
            $locked = Submission::query()->lockForUpdate()->findOrFail($submission->id);
            if ($locked->user_id === $actor->id && ! $actor->hasRole(\App\Domain\Identity\Models\Role::SUPER_ADMIN)) {
                throw new AuthorizationException("You can't moderate your own submission.");
            }

            if ($locked->status === SubmissionStatus::Approved && $locked->product_id !== null) {
                return new ModerationOutcome(Product::withTrashed()->findOrFail($locked->product_id), false);
            }
            if ($locked->status !== SubmissionStatus::Submitted || $locked->product_id === null) {
                throw ValidationException::withMessages(['status' => 'This submission is not waiting for review.']);
            }

            $product = $this->approve->handle($actor, Product::query()->findOrFail($locked->product_id));

            // If the submitter scheduled a launch date with this submission, activate or schedule it upon approval.
            $pendingLaunch = \App\Domain\Launch\Models\Launch::query()
                ->where('product_id', $product->id)
                ->where('status', \App\Domain\Launch\Enums\LaunchStatus::PendingApproval->value)
                ->first();
            if ($pendingLaunch !== null) {
                $isTodayOrPast = $pendingLaunch->launch_date && $pendingLaunch->launch_date->toDateString() <= now()->toDateString();
                $pendingLaunch->forceFill([
                    'status' => $isTodayOrPast
                        ? \App\Domain\Launch\Enums\LaunchStatus::Live
                        : \App\Domain\Launch\Enums\LaunchStatus::Scheduled,
                    'activated_at' => $isTodayOrPast ? now() : null,
                ])->save();
            }

            $locked->forceFill([
                'status' => SubmissionStatus::Approved, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'rejection_reason' => null,
            ])->save();

            Notifier::send($locked->user, ProductApproved::for($product), 'product:'.$product->id);
            PublishSubmissionAssets::dispatch($locked->id)->afterCommit();

            return new ModerationOutcome($product, true);
        });
    }
}
