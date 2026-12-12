<?php

namespace App\Domain\Search\Observers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Catalog\Models\Tag;

/** Keeps the search index in step when searchable data that lives on related models changes. */
class ReindexProducts
{
    /**
     * Published product ids captured before a category/tag delete cascades the pivots, keyed by model class + id.
     * Static: Laravel instantiates observers per event, so instance state would not survive deleting -> deleted.
     *
     * @var array<string, list<int>>
     */
    private static array $pending = [];

    private static function key(Category|Tag $m): string
    {
        return $m::class.':'.$m->getKey();
    }

    public function saved(Category|Tag|ProductFeature $model): void
    {
        if ($model instanceof ProductFeature) {
            $model->product?->reindex();
        } elseif ($model->wasChanged(['name', 'slug'])) {
            $model->products()->where('products.status', ProductStatus::Published->value)->searchable();
        }
    }

    public function deleting(Category|Tag|ProductFeature $model): void
    {
        if (! $model instanceof ProductFeature) {
            // The FK cascade removes the pivots without model events, so remember who was affected.
            self::$pending[self::key($model)] = $model->products()
                ->where('products.status', ProductStatus::Published->value)
                ->pluck('products.id')->all();
        }
    }

    public function deleted(Category|Tag|ProductFeature $model): void
    {
        if ($model instanceof ProductFeature) {
            $model->product?->reindex();

            return;
        }

        $ids = self::$pending[self::key($model)] ?? [];
        unset(self::$pending[self::key($model)]);
        if ($ids !== []) {
            Product::query()->whereIn('id', $ids)->searchable();
        }
    }
}
