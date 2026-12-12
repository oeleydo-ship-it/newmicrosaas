<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Models\User;

/** Draft | Pending -> Published. A Suspended product must be unsuspended; Rejected must be resubmitted first. */
class ApproveProduct
{
    use ChangesProductStatus;

    public const FROM = [ProductStatus::Draft, ProductStatus::Pending];

    public function handle(User $actor, Product $product): Product
    {
        return $this->transition($actor, $product, 'product.approved', self::FROM, ProductStatus::Published);
    }
}
