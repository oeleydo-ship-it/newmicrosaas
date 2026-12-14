<?php

namespace App\Domain\Community\Actions;

use App\Domain\Community\Models\Review;
use App\Domain\Community\Models\ReviewRevision;
use Illuminate\Support\Facades\DB;

class UpdateReview
{
    public function __construct(private RecalculateProductRating $recalc) {}

    /** Stores the previous content as a revision when anything changed, then recalculates the product rating. */
    public function handle(Review $review, array $data): Review
    {
        return DB::transaction(function () use ($review, $data) {
            $this->recalc->lock((int) Review::withTrashed()->whereKey($review->getKey())->value('product_id'));
            $locked = Review::query()->whereKey($review->getKey())->lockForUpdate()->firstOrFail();
            $new = [
                'rating' => (int) $data['rating'],
                'title' => filled($data['title'] ?? null) ? trim($data['title']) : null,
                'body' => trim($data['body']),
            ];

            if ($new === ['rating' => $locked->rating, 'title' => $locked->title, 'body' => $locked->body]) {
                return $locked;
            }

            ReviewRevision::query()->create(['review_id' => $locked->id, 'rating' => $locked->rating, 'title' => $locked->title, 'body' => $locked->body]);
            $locked->forceFill($new + ['edited_at' => now()])->save();
            $this->recalc->handle($locked->product_id);

            return $locked;
        });
    }
}
