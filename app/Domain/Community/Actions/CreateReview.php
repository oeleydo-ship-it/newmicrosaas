<?php

namespace App\Domain\Community\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\Review;
use App\Models\User;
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
