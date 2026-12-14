<?php

namespace App\Domain\Community\Actions;

use App\Domain\Community\Models\Review;
use App\Domain\Community\Services\Notifier;
use App\Models\User;
use App\Notifications\ReviewResponded;

/** The verified owner's single response per review (replaced on edit). Does not touch ratings. */
class RespondToReview
{
    public function handle(User $owner, Review $review, string $body): Review
    {
        $review->forceFill(['owner_response' => trim($body), 'owner_responded_at' => now(), 'owner_responder_id' => $owner->id])->save();

        // The author hears about the first response only (edits reuse the dedupe key); an anonymised review has no author.
        if ($review->user_id !== null && $review->user_id !== $owner->id && $review->user) {
            $product = $review->product;
            Notifier::send($review->user, new ReviewResponded($review->id, $product->id, $product->name, $product->slug), 'review:'.$review->id);
        }

        return $review;
    }

    public function remove(Review $review): Review
    {
        $review->forceFill(['owner_response' => null, 'owner_responded_at' => null, 'owner_responder_id' => null])->save();

        return $review;
    }
}
