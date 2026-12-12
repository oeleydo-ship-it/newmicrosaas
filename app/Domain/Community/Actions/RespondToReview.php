<?php

namespace App\Domain\Community\Actions;

use App\Domain\Community\Models\Review;
use App\Models\User;

/** The verified owner's single response per review (replaced on edit). Does not touch ratings. */
class RespondToReview
{
    public function handle(User $owner, Review $review, string $body): Review
    {
        $review->forceFill(['owner_response' => trim($body), 'owner_responded_at' => now(), 'owner_responder_id' => $owner->id])->save();

        return $review;
    }

    public function remove(Review $review): Review
    {
        $review->forceFill(['owner_response' => null, 'owner_responded_at' => null, 'owner_responder_id' => null])->save();

        return $review;
    }
}
