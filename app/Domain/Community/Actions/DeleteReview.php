<?php

namespace App\Domain\Community\Actions;

use App\Domain\Community\Models\Review;
use Illuminate\Support\Facades\DB;

class DeleteReview
{
    public function __construct(private RecalculateProductRating $recalc) {}

    public function handle(Review $review): void
    {
        DB::transaction(function () use ($review) {
            $this->recalc->lock($review->product_id);
            $review->delete();
            $this->recalc->handle($review->product_id);
        });
    }
}
