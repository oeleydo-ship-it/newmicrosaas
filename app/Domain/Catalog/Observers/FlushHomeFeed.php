<?php

namespace App\Domain\Catalog\Observers;

use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Discovery\Services\AlternativeTools;
use Illuminate\Database\Eloquent\Model;

/** Drops the cached homepage feed and alternatives tool list whenever a product/category changes. */
class FlushHomeFeed
{
    public function saved(Model $model): void
    {
        HomeFeed::forget();
        AlternativeTools::forget();
    }

    public function deleted(Model $model): void
    {
        HomeFeed::forget();
        AlternativeTools::forget();
    }

    public function restored(Model $model): void
    {
        HomeFeed::forget();
        AlternativeTools::forget();
    }
}
