<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\SlugRetry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Admin-created product: Draft or Published directly. (No submitter column exists yet, so owner_id stays null.) */
class CreateProduct
{
    use SaveProductDetails;

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data): Product
    {
        $explicitSlug = filled($data['slug'] ?? null);
        $status = ProductStatus::from($data['status'] ?? 'draft');

        return SlugRetry::run(fn () => DB::transaction(function () use ($actor, $data, $explicitSlug, $status) {
            $product = Product::create([
                'name' => $data['name'],
                'slug' => $explicitSlug ? $data['slug'] : null, // null: HasUniqueSlug generates a fresh one on every attempt
                'tagline' => $data['tagline'] ?? null,
                'description' => $data['description'] ?? null,
                'website_url' => $data['website_url'] ?? null,
                'pricing_model' => $data['pricing_model'] ?? 'unknown',
                'product_type' => $data['product_type'] ?? 'other',
                'status' => $status,
                'published_at' => $status === ProductStatus::Published ? now() : null,
            ]);

            $this->syncRelations($product, $data);

            AuditLog::record($actor, 'product.created', $product, ['status' => $status->value, 'slug' => $product->slug]);

            return $product;
        }), regenerates: ! $explicitSlug);
    }
}
