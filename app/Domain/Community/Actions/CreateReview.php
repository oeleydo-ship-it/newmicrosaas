<?php

namespace App\Domain\Community\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\Review;
use App\Domain\Community\Services\Notifier;
use App\Models\User;
use App\Notifications\ReviewReceived;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateReview
{
    public function __construct(private RecalculateProductRating $recalc) {}

    /** @param array{rating: int, title?: ?string, body: string} $data */
    public function handle(User $user, Product $product, array $data): Review
    {
        try {
            return DB::transaction(function () use ($user, $product, $data) {
                // Serialises concurrent writes for this product (duplicate check + aggregate recompute).
                $locked = Product::query()->whereKey($product->getKey())->lockForUpdate()->first();
                if (! $locked || $locked->status !== ProductStatus::Published) {
                    throw ValidationException::withMessages(['review' => 'This product cannot be reviewed.']);
                }

                // Counts hidden reviews too (soft-deleted ones are excluded by the model scope): a moderated
                // review cannot be replaced by deleting it, and a self-deleted one can.
                if (Review::query()->where('product_id', $locked->id)->where('user_id', $user->id)->exists()) {
                    throw self::alreadyReviewed();
                }

                $review = Review::query()->create([
                    'product_id' => $locked->id,
                    'user_id' => $user->id,
                    'rating' => $data['rating'],
                    'title' => filled($data['title'] ?? null) ? trim($data['title']) : null,
                    'body' => trim($data['body']),
                ]);

                $this->recalc->handle($locked->id);

                // Good reviews become social proof on the maker's site (reviewer shown as "First L.", like on the listing).
                if ((int) $review->rating >= 4) {
                    app(\App\Domain\SocialProof\Services\SocialProofRecorder::class)->record($locked->id, \App\Domain\SocialProof\Models\SocialProofEvent::REVIEW, [
                        'review_id' => $review->id,
                        'rating' => (int) $review->rating,
                        'text' => \Illuminate\Support\Str::limit(trim(strip_tags((string) ($review->title ?: $review->body))), 120),
                        'actor' => \App\Domain\SocialProof\Services\SocialProofFeed::shortName((string) $user->name),
                    ]);
                }

                // Tell the verified owner (once per review; queued after commit). Owners cannot review, so never self.
                $owner = $locked->owner_id !== null && $locked->owner_id !== $user->id ? $locked->owner : null;
                if ($owner) {
                    Notifier::send($owner, new ReviewReceived($review->id, $locked->id, $locked->name, $locked->slug, $review->rating), 'review:'.$review->id);
                }

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            throw self::alreadyReviewed();
        }
    }

    private static function alreadyReviewed(): ValidationException
    {
        return ValidationException::withMessages(['review' => 'You have already reviewed this product.']);
    }
}
