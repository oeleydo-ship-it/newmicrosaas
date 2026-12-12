<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Concerns\HasUniqueSlug;
use Database\Factories\TagFactory;
use App\Domain\Search\Observers\ReindexProducts;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[ObservedBy(ReindexProducts::class)]
#[Fillable(['name', 'slug'])]
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory, HasUniqueSlug;

    protected static function newFactory(): TagFactory
    {
        return TagFactory::new();
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_tags');
    }
}
