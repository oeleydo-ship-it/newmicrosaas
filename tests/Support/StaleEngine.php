<?php

namespace Tests\Support;

use App\Domain\Catalog\Models\Product;
use Laravel\Scout\Builder;
use Laravel\Scout\Engines\CollectionEngine;

/** Simulates an index holding stale documents: every product (even suspended/trashed) is returned as a hit. */
class StaleEngine extends CollectionEngine
{
    public function search(Builder $builder)
    {
        $all = Product::withTrashed()->get()->all();

        return ['results' => $all, 'total' => count($all)];
    }

    public function paginate(Builder $builder, $perPage, $page)
    {
        return $this->search($builder);
    }
}
