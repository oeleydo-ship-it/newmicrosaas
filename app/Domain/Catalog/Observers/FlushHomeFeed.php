<?php

namespace App\Domain\Catalog\Observers;

use App\Domain\Catalog\Services\HomeFeed;
use Illuminate\Database\Eloquent\Model;

/** Drops the cached homepage feed whenever a product/category changes. */
class FlushHomeFeed
{
    public function saved(Model $model): void
    {
        HomeFeed::forget();
    }

    public function deleted(Model $model): void
    {
        HomeFeed::forget();
    }

    public function restored(Model $model): void
    {
        HomeFeed::forget();
    }
}
