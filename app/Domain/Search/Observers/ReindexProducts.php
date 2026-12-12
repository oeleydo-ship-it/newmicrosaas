<?php

namespace App\Domain\Search\Observers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Catalog\Models\Tag;

/** Keeps the search index in step when searchable data that lives on related models changes. */
class ReindexProducts
{
    public function saved(Category|Tag|ProductFeature $model): void
    {
        $this->reindex($model, $model instanceof ProductFeature || $model->wasChanged(['name', 'slug']));
    }

    public function deleted(Category|Tag|ProductFeature $model): void
    {
        // Category/Tag pivots are removed by FK cascade, so only a feature delete needs an explicit re-index.
        $this->reindex($model, $model instanceof ProductFeature);
    }

    private function reindex(Category|Tag|ProductFeature $model, bool $should): void
    {
        if (! $should) {
            return;
        }

        if ($model instanceof ProductFeature) {
            $model->product?->reindex();

            return;
        }

        $model->products()->where('products.status', ProductStatus::Published->value)->searchable();
    }
}
