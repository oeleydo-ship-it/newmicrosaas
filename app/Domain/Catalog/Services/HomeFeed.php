<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class HomeFeed
{
    public const KEY = 'home:feed:v1';

    public const TTL = 300;

    private const LIMIT = 8;

    /**
     * @return array{featured: list<array>, trending: array<string, list<array>>, todayLaunches: list<array>, recent: list<array>, topRated: list<array>, categories: list<array>}
     */
    public static function build(): array
    {
        return Cache::remember(self::KEY, self::TTL, fn () => self::compute());
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }

    private static function compute(): array
    {
        $windows = ['today' => now()->subDay(), 'week' => now()->subWeek(), 'month' => now()->subMonth(), 'all' => null];

        $trending = [];
        foreach ($windows as $key => $since) {
            $trending[$key] = self::cards(
                self::published()
                    ->when($since, fn (Builder $q) => $q->where('published_at', '>=', $since))
                    ->orderByDesc('votes_count')->orderByDesc('published_at')->orderByDesc('id'),
            );
        }

        return [
            'featured' => self::cards(self::published()->where('is_featured', true)->orderByDesc('featured_at')->orderByDesc('published_at')->orderByDesc('id')),
            'trending' => $trending,
            // Launches table arrives with the launches task.
            'todayLaunches' => [],
            'recent' => self::cards(self::published()->orderByDesc('published_at')->orderByDesc('id')),
            'topRated' => self::cards(
                self::published()->where('reviews_count', '>', 0)->whereNotNull('rating_avg')
                    ->orderByRaw('weighted_rating desc nulls last')->orderByDesc('rating_avg')->orderByDesc('reviews_count')->orderByDesc('id'),
            ),
            'categories' => self::categories(),
        ];
    }

    private static function published(): Builder
    {
        return Product::query()->where('status', ProductStatus::Published->value);
    }

    private static function cards(Builder $query): array
    {
        return $query->with('categories:id,name,slug')->limit(self::LIMIT)->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'tagline' => $p->tagline,
                'logo_url' => $p->logo_path ? asset('storage/'.ltrim($p->logo_path, '/')) : null,
                'pricing_model' => $p->pricing_model,
                'votes_count' => $p->votes_count,
                'rating_avg' => $p->rating_avg !== null ? (float) $p->rating_avg : null,
                'reviews_count' => $p->reviews_count,
                'is_featured' => $p->is_featured,
                'category' => $p->categories->first()?->only(['name', 'slug']),
            ])->all();
    }

    private static function categories(): array
    {
        return Category::query()
            ->whereNull('parent_id')
            ->withCount(['products' => fn (Builder $q) => $q->where('products.status', ProductStatus::Published->value)])
            ->orderByDesc('products_count')->orderBy('sort_order')->orderBy('name')
            ->limit(12)->get()
            ->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'icon' => $c->icon,
                'products_count' => (int) $c->products_count,
            ])->all();
    }
}
