<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sets is_featured + featured_at. Only Published products can be featured. */
class FeatureProduct
{
    public function handle(User $actor, Product $product): Product
    {
        return DB::transaction(function () use ($actor, $product) {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->getKey());

            if ($locked->status !== ProductStatus::Published) {
                throw ValidationException::withMessages(['status' => 'Only published products can be featured.']);
            }
            if ($locked->is_featured) {
                throw ValidationException::withMessages(['status' => 'This product is already featured.']);
            }

            $locked->is_featured = true;
            $locked->featured_at = now();
            $locked->save();

            AuditLog::record($actor, 'product.featured', $locked, ['before' => false, 'after' => true]);
            $product->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
