<?php

namespace App\Domain\Catalog\Models;

use Database\Factories\ProductLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'label', 'url', 'type'])]
class ProductLink extends Model
{
    /** @use HasFactory<ProductLinkFactory> */
    use HasFactory;

    protected static function newFactory(): ProductLinkFactory
    {
        return ProductLinkFactory::new();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
