<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Models\User;

/** Pending -> Rejected, reason required (max 1000). Rejected -> Pending happens only through edit/resubmit by the submitter. */
class RejectProduct
{
    use ChangesProductStatus;

    public const FROM = [ProductStatus::Pending];

    public function handle(User $actor, Product $product, ?string $reason): Product
    {
        $reason = $this->cleanReason($reason);

        return $this->transition($actor, $product, 'product.rejected', self::FROM, ProductStatus::Rejected, ['reason' => $reason]);
    }
}
