<?php

namespace App\Domain\Catalog\Models;

use Database\Factories\ProductAliasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A host (lowercase, no leading "www.") that identifies an existing product, used by duplicate detection. */
#[Fillable(['product_id', 'domain', 'kind'])]
class ProductAlias extends Model
{
    /** @use HasFactory<ProductAliasFactory> */
    use HasFactory;

    public const KINDS = ['canonical', 'alias', 'redirect'];

    protected static function newFactory(): ProductAliasFactory
    {
        return ProductAliasFactory::new();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
