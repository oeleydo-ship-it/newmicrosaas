<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;

/** Relation syncing shared by CreateProduct/UpdateProduct. Always goes through the reindexing wrappers/models. */
trait SaveProductDetails
{
    /** @param array<string, mixed> $data */
    protected function syncRelations(Product $product, array $data): void
    {
        if (array_key_exists('categories', $data)) {
            $product->syncCategories(array_map('intval', $data['categories'] ?? []));
        }
        if (array_key_exists('tags', $data)) {
            $product->syncTags(array_map('intval', $data['tags'] ?? []));
        }
        if (array_key_exists('features', $data)) {
            $this->syncFeatures($product, $data['features'] ?? []);
        }
    }

    /** @param list<array{id?: int|null, title: string, description?: string|null}> $features */
    private function syncFeatures(Product $product, array $features): void
    {
        $existing = $product->features()->get()->keyBy('id');
        $keep = [];

        foreach (array_values($features) as $i => $row) {
            $feature = isset($row['id']) ? $existing->get((int) $row['id']) : null;
            $attrs = ['title' => $row['title'], 'description' => $row['description'] ?? null, 'sort_order' => $i];

            if ($feature) {
                $feature->fill($attrs)->save();
                $keep[] = $feature->id;
            } else {
                $keep[] = ProductFeature::create($attrs + ['product_id' => $product->id])->id;
            }
        }

        foreach ($existing->except($keep) as $gone) {
            $gone->delete();
        }

        $product->unsetRelation('features');
    }
}
