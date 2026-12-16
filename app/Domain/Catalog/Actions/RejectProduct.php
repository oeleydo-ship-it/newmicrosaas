<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/** Pending -> Rejected, reason required (max 1000). Rejected -> Pending happens only through edit/resubmit by the submitter. */
class RejectProduct
{
    use ChangesProductStatus;

    public const FROM = [ProductStatus::Pending];

    public function handle(User $actor, Product $product, ?string $reason): Product
    {
        if ($product->submitted_by !== null && $product->submitted_by === $actor->id && ! $actor->hasRole(\App\Domain\Identity\Models\Role::SUPER_ADMIN)) {
            throw new AuthorizationException("You can't moderate your own submission.");
        }
        $reason = $this->cleanReason($reason);

        return $this->transition($actor, $product, 'product.rejected', self::FROM, ProductStatus::Rejected, ['reason' => $reason]);
    }
}
