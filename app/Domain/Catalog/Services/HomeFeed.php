<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Discovery\Data\RankingWeights;
use App\Domain\Discovery\Data\TrendingWindow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;

class HomeFeed
{
    public const KEY = 'home:feed:v5';

    public const TTL = 300;

    private const LIMIT = 8;

    /** Products on one page of the homepage list. */
    public const PER_PAGE = 12;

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

        $lastWeek = self::cards(
            self::rankedOrder(
                self::published()
                    ->where(function (Builder $q) {
                        $q->where('published_at', '>=', now()->subDays(7))
                            ->orWhere(function (Builder $sub) {
                                $sub->whereNull('published_at')->where('created_at', '>=', now()->subDays(7));
                            });
                    })
            ),
            6,
        );

        if (count($lastWeek) < 3) {
            $lastWeek = self::cards(
                self::rankedOrder(self::published()),
                6,
            );
        }

        $isoWeek = now()->format('o-\WW');
        $topThisWeek = self::cards(self::rankedOrder(self::publishedThisWeek()), 12);

        $ranked = self::cards(self::rankedOrder(self::published()), 24);

        return [
            'ranked' => $ranked,
            'featured' => self::cards(self::rankedOrder(self::published()->where('is_featured', true))),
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
                self::updatedOrder(self::published()),
                12,
            ),
            'categories' => self::categories(),
        ];
    }

    /** Deterministic engagement ranking: Votes (10x) + Outbound Site Clicks (3x) + Views (1x), never random. */
    public static function rankedOrder(Builder $query): Builder
    {
        return $query
            ->orderByRaw('(votes_count * 10 + outbound_clicks_count * 3 + views_count) desc')
            ->orderByDesc('votes_count')
            ->orderByDesc('outbound_clicks_count')
            ->orderByDesc('views_count')
            ->orderByRaw('published_at desc nulls last')
            ->orderByDesc('id');
    }

    /** Shared with the directory's "trending" sort: highest stored window score first, then deterministic engagement score. */
    public static function trendingOrder(Builder $query, ?TrendingWindow $window = null): Builder
    {
        $window ??= TrendingWindow::fromConfig(null);

        return $query
            ->orderByDesc($window->column())
            ->orderByRaw('(votes_count * 10 + outbound_clicks_count * 3 + views_count) desc')
            ->orderByDesc('votes_count')
            ->orderByDesc('outbound_clicks_count')
            ->orderByDesc('views_count')
            ->orderByRaw('published_at desc nulls last')
            ->orderByDesc('id');
    }

    /** Top rated: Bayesian weighted_rating, only products with enough visible reviews (ranking.top_rated.min_reviews). */
    public static function topRatedOrder(Builder $query): Builder
    {
        return $query->where('reviews_count', '>=', RankingWeights::topRatedMinReviews())->whereNotNull('weighted_rating')
            ->orderByDesc('weighted_rating')->orderByDesc('rating_avg')->orderByDesc('reviews_count')->orderByDesc('id');
    }

    public static function updatedOrder(Builder $query): Builder
    {
        return $query->orderByRaw('COALESCE(last_activity_at, published_at, created_at) desc')->orderByDesc('id');
    }

    /**
     * One numbered page of the homepage list. `today` ranks every published product, `week` only this week's,
     * `updated` puts the latest activity first. A page past the end shows the last page.
     *
     * @param  'today'|'week'|'updated'  $tab
     */
    public static function listing(string $tab, ?string $category, int $page): LengthAwarePaginator
    {
        $query = ($tab === 'week' ? self::publishedThisWeek() : self::published())
            ->when($category, fn (Builder $q, string $slug) => $q->whereHas('categories', fn ($c) => $c->where('categories.slug', $slug)));
        $total = $query->count();
        $page = max(1, min($page, (int) ceil($total / self::PER_PAGE)));

        $tab === 'updated' ? self::updatedOrder($query) : self::rankedOrder($query);
        $cards = $query->with('categories:id,name,slug')->forPage($page, self::PER_PAGE)->get()
            ->map(fn (Product $p) => ProductCardPresenter::card($p));

        return (new LengthAwarePaginator($cards, $total, self::PER_PAGE, $page, ['path' => '/']))
            ->appends(array_filter(['list' => $tab === 'today' ? null : $tab, 'category' => $category]))
            ->fragment('products')
            ->onEachSide(1);
    }

    private static function publishedThisWeek(): Builder
    {
        $week = [now()->startOfWeek(), now()->endOfWeek()];

        return self::published()->where(function (Builder $q) use ($week) {
            $q->where('iso_week', now()->format('o-\WW'))
                ->orWhereBetween('published_at', $week)
                ->orWhere(fn (Builder $sub) => $sub->whereNull('published_at')->whereBetween('created_at', $week));
        });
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
