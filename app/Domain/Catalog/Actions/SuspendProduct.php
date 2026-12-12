<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Models\User;

/** Published -> Suspended, reason required. The model save removes it from the search index. */
class SuspendProduct
{
    use ChangesProductStatus;

    public const FROM = [ProductStatus::Published];

    public function handle(User $actor, Product $product, ?string $reason): Product
    {
        $reason = $this->cleanReason($reason);

        return $this->transition($actor, $product, 'product.suspended', self::FROM, ProductStatus::Suspended, ['reason' => $reason]);
    }
}
