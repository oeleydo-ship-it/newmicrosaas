<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UnfeatureProduct
{
    public function handle(User $actor, Product $product): Product
    {
        return DB::transaction(function () use ($actor, $product) {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->getKey());

            if (! $locked->is_featured) {
                throw ValidationException::withMessages(['status' => 'This product is not featured.']);
            }

            $locked->is_featured = false;
            $locked->featured_at = null;
            $locked->save();

            AuditLog::record($actor, 'product.unfeatured', $locked, ['before' => true, 'after' => false]);
            $product->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
