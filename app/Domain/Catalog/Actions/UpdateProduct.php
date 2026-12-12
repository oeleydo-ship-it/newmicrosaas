<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Redirect;
use App\Domain\Catalog\Services\SlugRetry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Edits content fields only. Status is never changed here (use the status actions). A slug change leaves a redirect from the old URL. */
class UpdateProduct
{
    use SaveProductDetails;

    private const FIELDS = ['name', 'tagline', 'description', 'website_url', 'pricing_model', 'product_type'];

    /** @param array<string, mixed> $data */
    public function handle(User $actor, Product $product, array $data): Product
    {
        return SlugRetry::run(fn () => DB::transaction(function () use ($actor, $product, $data) {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->getKey());
            $oldSlug = $locked->slug;

            $locked->fill(array_intersect_key($data, array_flip(self::FIELDS)));
            if (filled($data['slug'] ?? null)) {
                $locked->slug = $data['slug'];
            }
            $changed = array_keys($locked->getDirty());
            $locked->save();

            $this->syncRelations($locked, $data);

            if ($locked->slug !== $oldSlug) {
                Redirect::record('/products/'.$oldSlug, '/products/'.$locked->slug);
            }

            AuditLog::record($actor, 'product.updated', $locked, ['changed' => $changed, 'slug_before' => $oldSlug, 'slug_after' => $locked->slug]);
            $product->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        }), regenerates: false);
    }
}
