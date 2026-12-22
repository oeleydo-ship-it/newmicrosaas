<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Concerns\HasUniqueSlug;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Observers\FlushHomeFeed;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Submission\HostKey;
use App\Models\User;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

/**
 * Soft-deleted products KEEP their slug reserved: products.slug has a plain
 * unique index (not partial), so a slug is never recycled and old URLs can't
 * silently point at a different product.
 */
#[ObservedBy(FlushHomeFeed::class)]
#[Fillable(['owner_id', 'name', 'slug', 'tagline', 'description', 'website_url', 'logo_path', 'status', 'pricing_model', 'starting_price', 'affiliate_commission', 'promo_code', 'promo_description', 'last_verified_at', 'backlink_verified_at', 'dofollow_enabled', 'iso_week', 'product_type', 'is_featured', 'featured_at', 'votes_count', 'views_count', 'outbound_clicks_count', 'rating_avg', 'reviews_count', 'weighted_rating', 'published_at', 'submitted_by', 'founders', 'tech_stack', 'indie_tags', 'alternatives_to', 'is_unique', 'forum_thread_id', 'status_badges', 'last_activity_at'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasUniqueSlug, Searchable, SoftDeletes;

    protected static function booted(): void
    {
        // Keep the indexed duplicate-detection host in step with website_url (unparseable URLs store null).
        static::saving(function (Product $p) {
            if (! $p->exists || $p->isDirty('website_url')) {
                $p->website_host = HostKey::make()->fromUrl($p->website_url);
            }
        });
    }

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
            'trending_score_today' => 'float',
            'trending_score_week' => 'float',
            'trending_score_month' => 'float',
            'trending_score_all' => 'float',
            'trending_scored_at' => 'datetime',
            'published_at' => 'datetime',
            'founders' => 'array',
            'tech_stack' => 'array',
            'indie_tags' => 'array',
            'alternatives_to' => 'array',
            'is_unique' => 'boolean',
            'status_badges' => 'array',
            'last_verified_at' => 'datetime',
            'backlink_verified_at' => 'datetime',
            'dofollow_enabled' => 'boolean',
            'last_activity_at' => 'datetime',
            'content_updated_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** The user who submitted this listing (not a verified owner). */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function forumThread(): BelongsTo
    {
        return $this->belongsTo(\App\Domain\Forum\Models\ForumPost::class, 'forum_thread_id');
    }

    public function changelogs(): HasMany
    {
        return $this->hasMany(ProductChangelog::class, 'product_id')->orderByDesc('created_at')->orderByDesc('id');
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
        $this->reindex();

        return $r;
    }

    public function attachCategory(int $id): void
    {
        $this->categories()->syncWithoutDetaching([$id]);
        HomeFeed::forget();
        $this->reindex();
    }

    public function detachCategory(int $id): void
    {
        $this->categories()->detach($id);
        HomeFeed::forget();
        $this->reindex();
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'product_tags');
    }

    /** Use these (not tags()->sync) so the search index follows tag changes. */
    public function syncTags(array $ids): array
    {
        $r = $this->tags()->sync($ids);
        $this->reindex();

        return $r;
    }

    public function attachTag(int $id): void
    {
        $this->tags()->syncWithoutDetaching([$id]);
        $this->reindex();
    }

    public function detachTag(int $id): void
    {
        $this->tags()->detach($id);
        $this->reindex();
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

    /** Push this product to the index if (and only if) it is publicly searchable. */
    public function reindex(): void
    {
        if ($this->shouldBeSearchable()) {
            $this->searchable();
        }
    }

    /** Only published (and not soft-deleted: Scout removes those on delete) products live in the search index. */
    public function shouldBeSearchable(): bool
    {
        return $this->status === ProductStatus::Published && ! $this->trashed();
    }

    /** Eager-load what toSearchableArray needs for a whole batch (also used by queued index jobs). */
    public function makeSearchableUsing(Collection $models): Collection
    {
        return $models->load(['categories:id,name,slug', 'tags:id,name,slug', 'features:id,product_id,title']);
    }

    /** @return array<string, mixed> */
    public function toSearchableArray(): array
    {
        $this->loadMissing(['categories:id,name,slug', 'tags:id,name,slug', 'features:id,product_id,title']);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'tagline' => $this->tagline,
            'description' => Str::limit(trim(strip_tags((string) $this->description)), 1000, ''),
            'categories' => $this->categories->pluck('name')->values()->all(),
            'category_slugs' => $this->categories->pluck('slug')->values()->all(),
            'tags' => $this->tags->pluck('name')->values()->all(),
            'tag_slugs' => $this->tags->pluck('slug')->values()->all(),
            'features' => $this->features->pluck('title')->values()->all(),
            'status' => $this->status?->value,
            'pricing_model' => $this->pricing_model,
            'product_type' => $this->product_type,
            'rating_avg' => $this->rating_avg !== null ? (float) $this->rating_avg : null,
            'weighted_rating' => $this->weighted_rating !== null ? (float) $this->weighted_rating : null,
            'reviews_count' => (int) $this->reviews_count,
            'votes_count' => (int) $this->votes_count,
            'trending_score_today' => (float) $this->trending_score_today,
            'trending_score_week' => (float) $this->trending_score_week,
            'trending_score_month' => (float) $this->trending_score_month,
            'trending_score_all' => (float) $this->trending_score_all,
            'published_at' => $this->published_at?->getTimestamp(),
        ];
    }
}
