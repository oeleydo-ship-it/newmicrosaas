<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Concerns\HasUniqueSlug;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Observers\FlushHomeFeed;
use App\Domain\Catalog\Services\HomeFeed;
use App\Models\User;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Soft-deleted products KEEP their slug reserved: products.slug has a plain
 * unique index (not partial), so a slug is never recycled and old URLs can't
 * silently point at a different product.
 */
#[ObservedBy(FlushHomeFeed::class)]
#[Fillable(['owner_id', 'name', 'slug', 'tagline', 'description', 'website_url', 'logo_path', 'status', 'pricing_model', 'product_type', 'is_featured', 'featured_at', 'votes_count', 'rating_avg', 'reviews_count', 'weighted_rating', 'published_at'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasUniqueSlug, SoftDeletes;

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'is_featured' => 'boolean',
            'featured_at' => 'datetime',
            'rating_avg' => 'decimal:2',
            'published_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'product_categories');
    }

    /** Use these (not categories()->sync) so the cached homepage feed is invalidated. */
    public function syncCategories(array $ids): array
    {
        $r = $this->categories()->sync($ids);
        HomeFeed::forget();

        return $r;
    }

    public function attachCategory(int $id): void
    {
        $this->categories()->syncWithoutDetaching([$id]);
        HomeFeed::forget();
    }

    public function detachCategory(int $id): void
    {
        $this->categories()->detach($id);
        HomeFeed::forget();
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'product_tags');
    }

    public function features(): HasMany
    {
        return $this->hasMany(ProductFeature::class)->orderBy('sort_order');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function links(): HasMany
    {
        return $this->hasMany(ProductLink::class);
    }
}
