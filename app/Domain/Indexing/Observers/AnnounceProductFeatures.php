<?php

namespace App\Domain\Indexing\Observers;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Discovery\Jobs\SitemapGenerator;
use App\Domain\Indexing\Services\PublicPage;
use App\Domain\Indexing\Services\SubmissionQueue;

/** The feature list is text on the product page, but lives in a table of its own. */
class AnnounceProductFeatures
{
    public function __construct(private readonly SubmissionQueue $queue) {}

    public function saved(ProductFeature $feature): void
    {
        if ($feature->wasRecentlyCreated || $feature->wasChanged(['title', 'description'])) {
            $this->deleted($feature);
        }
    }

    public function deleted(ProductFeature $feature): void
    {
        $product = Product::query()->find($feature->product_id);
        if ($product === null || ! PublicPage::isIndexable($product)) {
            return;
        }
        Product::query()->whereKey($product->id)->toBase()->update(['content_updated_at' => now()]);
        SitemapGenerator::markStale();
        $this->queue->announce($product, 'updated');
    }
}
