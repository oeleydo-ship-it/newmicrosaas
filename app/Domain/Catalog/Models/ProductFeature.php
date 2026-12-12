<?php

namespace App\Domain\Catalog\Models;

use Database\Factories\ProductFeatureFactory;
use App\Domain\Search\Observers\ReindexProducts;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(ReindexProducts::class)]
#[Fillable(['product_id', 'title', 'description', 'sort_order'])]
class ProductFeature extends Model
{
    /** @use HasFactory<ProductFeatureFactory> */
    use HasFactory;

    protected static function newFactory(): ProductFeatureFactory
    {
        return ProductFeatureFactory::new();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
