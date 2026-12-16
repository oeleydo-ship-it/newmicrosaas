<?php

namespace App\Domain\Catalog\Queries;

use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Catalog\Support\FounderBadges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ProductDirectoryQuery
{
    public const PER_PAGE = 24;

    public const SORTS = ['recent', 'popular', 'rated', 'trending', 'updated'];

    /**
     * Strip a raw request filter array down to the supported, validated values.
     * Unknown/invalid values are dropped (so they fall back to the defaults).
     *
     * @return array{q?: string, category?: string, tag?: string, pricing?: string, min_rating?: int, type?: string}
     */
    public static function normalizeFilters(array $filters): array
    {
        $out = [];
        $str = fn ($v, int $max) => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;

        if (($q = $str($filters['q'] ?? null, 100)) !== null) {
            $out['q'] = $q;
        }
        foreach (['category', 'tag'] as $key) {
            if (($v = $str($filters[$key] ?? null, 100)) !== null) {
                $out[$key] = $v;
            }
        }
        if (is_string($filters['pricing'] ?? null) && PricingModel::tryFrom($filters['pricing'])) {
            $out['pricing'] = $filters['pricing'];
        }
        if (is_string($filters['type'] ?? null) && ProductType::tryFrom($filters['type'])) {
            $out['type'] = $filters['type'];
        }
        if (is_string($filters['badge'] ?? null) && in_array($filters['badge'], FounderBadges::keys(), true)) {
            $out['badge'] = $filters['badge'];
        }
        $rating = $filters['min_rating'] ?? null;
        if ((is_string($rating) || is_int($rating)) && preg_match('/^[1-5]$/', (string) $rating)) {
            $out['min_rating'] = (int) $rating;
        }

        return $out;
    }

    public static function normalizeSort(mixed $sort): string
    {
        return is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : 'recent';
    }

    /**
     * Published products only. The current page comes from the request (?page=); a page past the end
     * yields an empty paginator, not an error.
     */
    public static function paginate(array $filters, string $sort): LengthAwarePaginator
    {
        $filters = self::normalizeFilters($filters);

        $query = HomeFeed::published()
            ->with(['categories:id,name,slug', 'tags:id,name,slug'])
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $like = '%'.addcslashes($term, '\\%_').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'ilike', $like)->orWhere('tagline', 'ilike', $like));
            })
            // An unknown category/tag slug is a real filter on a non-existent entity: it yields an empty list (by design).
            ->when($filters['category'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('categories', fn ($c) => $c->where('categories.slug', $slug)))
            ->when($filters['tag'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('tags', fn ($t) => $t->where('tags.slug', $slug)))
            ->when($filters['pricing'] ?? null, fn (Builder $q, string $v) => $q->where('pricing_model', $v))
            ->when($filters['type'] ?? null, fn (Builder $q, string $v) => $q->where('product_type', $v))
            ->when($filters['badge'] ?? null, fn (Builder $q, string $v) => $q->whereJsonContains('status_badges', $v))
            ->when($filters['min_rating'] ?? null, fn (Builder $q, int $v) => $q->where('rating_avg', '>=', $v));

        match (self::normalizeSort($sort)) {
            'popular' => $query->orderByRaw('(votes_count + reviews_count) desc')->orderByRaw('published_at desc nulls last')->orderByDesc('id'),
            'rated' => HomeFeed::topRatedOrder($query),
            'trending' => HomeFeed::trendingOrder($query),
            'updated' => $query->orderByRaw('COALESCE(last_activity_at, published_at, created_at) desc')->orderByDesc('id'),
            default => $query->orderByRaw('published_at desc nulls last')->orderByDesc('id'),
        };

        return $query->paginate(self::PER_PAGE);
    }
}
