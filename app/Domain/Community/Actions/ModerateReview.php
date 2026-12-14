<?php

namespace App\Domain\Community\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Community\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Hide / unhide a review (moderators). Hidden reviews leave every aggregate; both directions are audited. */
class ModerateReview
{
    public function __construct(private RecalculateProductRating $recalc) {}

    public function hide(User $actor, Review $review, ?string $reason = null): Review
    {
        return DB::transaction(function () use ($actor, $review, $reason) {
            $this->recalc->lock($review->product_id);
            $review->forceFill(['hidden_at' => now(), 'hidden_by' => $actor->id, 'hidden_reason' => $reason])->save();
            $this->recalc->handle($review->product_id);
            AuditLog::record($actor, 'review.hidden', $review, ['product_id' => $review->product_id, 'reason' => $reason]);
            DB::table('review_reports')->where('review_id', $review->id)->whereNull('resolved_at')->update(['resolved_at' => now()]);

            return $review;
        });
    }

    public function unhide(User $actor, Review $review): Review
    {
        return DB::transaction(function () use ($actor, $review) {
            $this->recalc->lock($review->product_id);
            $review->forceFill(['hidden_at' => null, 'hidden_by' => null, 'hidden_reason' => null])->save();
            $this->recalc->handle($review->product_id);
            AuditLog::record($actor, 'review.unhidden', $review, ['product_id' => $review->product_id]);

            return $review;
        });
    }
}
