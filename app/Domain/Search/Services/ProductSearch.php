<?php

namespace App\Domain\Search\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Queries\ProductDirectoryQuery;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Discovery\Data\RankingWeights;
use App\Domain\Discovery\Data\TrendingWindow;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as PaginatorContract;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Laravel\Scout\Builder;
use Meilisearch\Exceptions\ExceptionInterface as MeilisearchException;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * Engine-backed product search (Scout). Filters come from ProductDirectoryQuery::normalizeFilters (shared
 * whitelist); category/tag slugs are re-resolved against the DB so engine filter strings only ever contain
 * enum values, integers 1-5 and slugs that exist - never raw user text.
 */
class ProductSearch
{
    public const PER_PAGE = 24;

    public const MAX_PAGE = 50;

    public const SUGGEST_LIMIT = 8;

    public const MAX_QUERY = 100;

    public const SORTS = ['relevance', 'recent', 'popular', 'rated', 'trending'];

    /** Strip control chars, collapse whitespace, trim, cap at MAX_QUERY (longer input is truncated, not rejected). */
    public static function cleanQuery(mixed $q): string
    {
        if (! is_string($q)) {
            return '';
        }
        $q = preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $q) ?? '';
        $q = trim(preg_replace('/\s+/u', ' ', $q) ?? '');

        return mb_substr($q, 0, self::MAX_QUERY);
    }

    public static function normalizeSort(mixed $sort): string
    {
        return is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : 'relevance';
    }

    public static function normalizePage(mixed $page): int
    {
        $n = (is_string($page) || is_int($page)) && preg_match('/^\d{1,6}$/', (string) $page) ? (int) $page : 1;

        return max(1, min($n, self::MAX_PAGE));
    }

    /**
     * Whitelist raw filters. Returns null when a category/tag slug does not exist (=> no results).
     *
     * @return array{category?: string, tag?: string, pricing?: string, type?: string, min_rating?: int}|null
     */
    public function resolveFilters(array $raw): ?array
    {
        $f = ProductDirectoryQuery::normalizeFilters($raw);
        unset($f['q']);

        if (isset($f['category'])) {
            $slug = Category::query()->where('slug', $f['category'])->value('slug');
            if ($slug === null) {
                return null;
            }
            $f['category'] = $slug;
        }
        if (isset($f['tag'])) {
            $slug = Tag::query()->where('slug', $f['tag'])->value('slug');
            if ($slug === null) {
                return null;
            }
            $f['tag'] = $slug;
        }

        return $f;
    }

    /**
     * @return array{paginator: PaginatorContract, degraded: bool}
     */
    public function search(string $q, array $rawFilters, string $sort, int $page): array
    {
        $filters = $this->resolveFilters($rawFilters);
        if ($filters === null) {
            return ['paginator' => new LengthAwarePaginator([], 0, self::PER_PAGE, $page), 'degraded' => false];
        }

        try {
            $builder = $this->usesDatabaseEngine()
                ? $this->collectionBuilder($q, $filters, $sort)
                : $this->engineBuilder($q, $filters, $sort);

            // Defence in depth: the index can hold stale documents (failed/delayed queue job, status changed without
            // model events), so hydration only ever returns Published, non-trashed rows.
            $result = $builder->query(fn (EloquentBuilder $e) => $this->publishedOnly($e)->with(['categories:id,name,slug', 'tags:id,name,slug']))
                ->paginate(self::PER_PAGE, 'page', $page);

            // Stale hits dropped by hydration must not inflate the total. Approximation: only stale hits on the
            // current page are subtracted; stale hits on other pages stay counted until the index catches up.
            $expectedOnPage = max(0, min(self::PER_PAGE, $result->total() - ($page - 1) * self::PER_PAGE));
            $stale = max(0, $expectedOnPage - count($result->items()));
            $total = min(max(0, $result->total() - $stale), self::PER_PAGE * self::MAX_PAGE);

            return [
                'paginator' => new LengthAwarePaginator($result->items(), $total, self::PER_PAGE, $page),
                'degraded' => false,
            ];
        } catch (MeilisearchException|ClientExceptionInterface|TransferException $e) {
            // Only transport/engine failures degrade; programming errors (TypeError, LogicException...) surface.
            Log::error('Search engine unavailable, falling back to database query.', ['exception' => $e]);

            return ['paginator' => $this->fallback($q, $filters, $sort, $page), 'degraded' => true];
        }
    }

    /**
     * @return list<Product>
     */
    public function suggest(string $q): array
    {
        $q = self::cleanQuery($q);
        if (mb_strlen($q) < SearchLogger::MIN_LENGTH) {
            return [];
        }

        try {
            $builder = $this->usesDatabaseEngine() ? $this->collectionBuilder($q, [], 'relevance') : $this->engineSearch($q);

            return $builder->take(self::SUGGEST_LIMIT)
                ->query(fn (EloquentBuilder $e) => $this->publishedOnly($e)->with('categories:id,name,slug'))
                ->get()->take(self::SUGGEST_LIMIT)->values()->all();
        } catch (MeilisearchException|ClientExceptionInterface|TransferException $e) {
            Log::error('Search suggest failed.', ['exception' => $e]);

            return [];
        }
    }

    /** Every engine-side query is restricted to published documents (single place for the literal). */
    private function engineSearch(string $q): Builder
    {
        return Product::search($q)->where('status', ProductStatus::Published->value);
    }

    private function publishedOnly(EloquentBuilder $e): EloquentBuilder
    {
        // Scout hydrates with withTrashed(), so exclude trashed rows explicitly.
        return $e->where('products.status', ProductStatus::Published->value)->whereNull('products.deleted_at');
    }

    private function usesDatabaseEngine(): bool
    {
        return config('scout.driver') === 'collection';
    }

    /** Meilisearch & co: simple scalar filters + sort go through Scout where/orderBy (values quoted/escaped by the engine). */
    private function engineBuilder(string $q, array $f, string $sort): Builder
    {
        $b = $this->engineSearch($q);
        foreach (['pricing' => 'pricing_model', 'type' => 'product_type'] as $key => $field) {
            if (isset($f[$key])) {
                $b->where($field, $f[$key]);
            }
        }
        if (isset($f['category'])) {
            $b->where('category_slugs', $f['category']);
        }
        if (isset($f['tag'])) {
            $b->where('tag_slugs', $f['tag']);
        }
        if (isset($f['min_rating'])) {
            $b->where('rating_avg', '>=', (int) $f['min_rating']);
        }

        if ($sort === 'rated') {
            $b->where('reviews_count', '>=', RankingWeights::topRatedMinReviews());
        }

        $orders = match ($sort) {
            'popular' => [['votes_count', 'desc']],
            'trending' => [[TrendingWindow::fromConfig(null)->column(), 'desc'], ['votes_count', 'desc'], ['published_at', 'desc']],
            'rated' => [['weighted_rating', 'desc'], ['rating_avg', 'desc'], ['votes_count', 'desc']],
            'recent' => [['published_at', 'desc']],
            default => $q === '' ? [['published_at', 'desc']] : [],
        };
        foreach ($orders as [$col, $dir]) {
            $b->orderBy($col, $dir);
        }

        return $b;
    }

    /** Test/local "collection" driver: the engine runs in the database, so filters and sort go in its callback. */
    private function collectionBuilder(string $q, array $f, string $sort): Builder
    {
        return Product::search($q, function (EloquentBuilder $e) use ($f, $sort) {
            $e->when($f['pricing'] ?? null, fn ($e, $v) => $e->where('pricing_model', $v))
                ->when($f['type'] ?? null, fn ($e, $v) => $e->where('product_type', $v))
                ->when($f['min_rating'] ?? null, fn ($e, $v) => $e->where('rating_avg', '>=', $v))
                ->when($f['category'] ?? null, fn ($e, $v) => $e->whereHas('categories', fn ($c) => $c->where('categories.slug', $v)))
                ->when($f['tag'] ?? null, fn ($e, $v) => $e->whereHas('tags', fn ($t) => $t->where('tags.slug', $v)));

            match ($sort) {
                'popular' => $e->orderByDesc('votes_count')->orderByRaw('published_at desc nulls last'),
                'trending' => HomeFeed::trendingOrder($e),
                'rated' => HomeFeed::topRatedOrder($e)->orderByDesc('votes_count'),
                default => $e->orderByRaw('published_at desc nulls last'),
            };

            return $e;
        });
    }

    /** Postgres ILIKE fallback (name/tagline only) when the engine is down. */
    private function fallback(string $q, array $filters, string $sort, int $page): PaginatorContract
    {
        request()->merge(['page' => $page]);

        return ProductDirectoryQuery::paginate(
            ($q !== '' ? ['q' => $q] : []) + $filters,
            $sort === 'relevance' ? 'recent' : $sort,
        );
    }
}
