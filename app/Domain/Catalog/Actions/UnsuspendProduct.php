<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Models\User;

/** Suspended -> Published (only suspended products were ever published, so this restores the prior state). */
class UnsuspendProduct
{
    use ChangesProductStatus;

    public const FROM = [ProductStatus::Suspended];

    public function handle(User $actor, Product $product): Product
    {
        return $this->transition($actor, $product, 'product.unsuspended', self::FROM, ProductStatus::Published);
    }
}
