<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Discovery\Data\RankingWeights;
use App\Domain\Discovery\Data\TrendingWindow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class HomeFeed
{
    public const KEY = 'home:feed:v4';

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
        // Stored scores (RecomputeTrending); products with no recent activity score 0 and are not "trending".
        $trending = [];
        foreach (TrendingWindow::cases() as $window) {
            $trending[$window->value] = self::cards(
                self::trendingOrder(self::published()->where($window->column(), '>', 0), $window),
            );
        }

        $weekCol = TrendingWindow::Week->column();
        $lastWeek = self::cards(
            self::published()
                ->where(function (Builder $q) {
                    $q->where('published_at', '>=', now()->subDays(7))
                        ->orWhere(function (Builder $sub) {
                            $sub->whereNull('published_at')->where('created_at', '>=', now()->subDays(7));
                        });
                })
                ->orderByDesc('votes_count')
                ->orderByDesc($weekCol)
                ->orderByRaw('published_at desc nulls last')
                ->orderByDesc('id'),
            6,
        );

        if (count($lastWeek) < 3) {
            $lastWeek = self::cards(
                self::published()
                    ->orderByDesc('votes_count')
                    ->orderByDesc($weekCol)
                    ->orderByRaw('published_at desc nulls last')
                    ->orderByDesc('id'),
                6,
            );
        }

        $isoWeek = now()->format('o-\WW');
        $weekStart = now()->startOfWeek();
        $weekEnd = now()->endOfWeek();

        $topThisWeek = self::cards(
            self::published()
                ->where(function (Builder $q) use ($isoWeek, $weekStart, $weekEnd) {
                    $q->where('iso_week', $isoWeek)
                        ->orWhereBetween('published_at', [$weekStart, $weekEnd])
                        ->orWhere(function (Builder $sub) use ($weekStart, $weekEnd) {
                            $sub->whereNull('published_at')->whereBetween('created_at', [$weekStart, $weekEnd]);
                        });
                })
                ->orderByDesc('votes_count')
                ->orderByDesc('reviews_count')
                ->orderByDesc('id'),
            12,
        );

        return [
            'featured' => self::cards(self::published()->where('is_featured', true)->orderByRaw('featured_at desc nulls last')->orderByRaw('published_at desc nulls last')->orderByDesc('id')),
            'trending' => $trending,
            // Launches table arrives with the launches task.
            'todayLaunches' => [],
            'recent' => self::cards(self::published()->orderByRaw('published_at desc nulls last')->orderByDesc('id')),
            'topRated' => self::cards(
                self::topRatedOrder(self::published()),
            ),
            'topThisWeek' => $topThisWeek,
            'isoWeekLabel' => $isoWeek,
            'topLastWeek' => $lastWeek,
            'recentlyUpdated' => self::cards(
                self::published()->orderByRaw('COALESCE(last_activity_at, published_at, created_at) desc')->orderByDesc('id'),
                12,
            ),
            'categories' => self::categories(),
        ];
    }

    /** Shared with the directory's "trending" sort: highest stored window score first (default window: ranking.default_window). */
    public static function trendingOrder(Builder $query, ?TrendingWindow $window = null): Builder
    {
        $window ??= TrendingWindow::fromConfig(null);

        return $query->orderByDesc($window->column())->orderByDesc('votes_count')->orderByRaw('published_at desc nulls last')->orderByDesc('id');
    }

    /** Top rated: Bayesian weighted_rating, only products with enough visible reviews (ranking.top_rated.min_reviews). */
    public static function topRatedOrder(Builder $query): Builder
    {
        return $query->where('reviews_count', '>=', RankingWeights::topRatedMinReviews())->whereNotNull('weighted_rating')
            ->orderByDesc('weighted_rating')->orderByDesc('rating_avg')->orderByDesc('reviews_count')->orderByDesc('id');
    }

    public static function published(): Builder
    {
        return Product::query()->where('status', ProductStatus::Published->value);
    }

    private static function cards(Builder $query, int $limit = self::LIMIT): array
    {
        return $query->with('categories:id,name,slug')->limit($limit)->get()
            ->map(fn (Product $p) => ProductCardPresenter::card($p))->all();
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
