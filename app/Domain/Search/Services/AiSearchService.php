<?php

namespace App\Domain\Search\Services;

use App\Contracts\AiSearchTranslator;
use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Services\ViewerVotes;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * AI natural-language search: converts a free-text query into validated `{category?, pricing?, tags[], q}` filters
 * and executes the actual search exclusively against PostgreSQL / Meilisearch. Falls back to keyword search on error.
 */
final class AiSearchService
{
    public function __construct(
        private readonly AiSearchTranslator $translator,
        private readonly ProductSearch $search,
    ) {}

    public static function isEnabled(): bool
    {
        $override = DB::table('platform_settings')->where('key', 'ai_search_enabled')->value('value');
        if ($override !== null && $override !== '') {
            return filter_var($override, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) config('ai.search_enabled', true);
    }

    /**
     * @return array{
     *     filters: array{category: ?string, pricing: ?string, tags: list<string>, q: string},
     *     products: list<array<string, mixed>>,
     *     total: int,
     *     fallback: bool,
     *     search_url: string
     * }
     */
    public function search(string $rawQuery, ?User $viewer = null, int $page = 1): array
    {
        $query = ProductSearch::cleanQuery($rawQuery);
        $allowedCategories = Category::query()->pluck('name', 'slug')->all();
        $allowedTags = Tag::query()->pluck('name', 'slug')->all();
        $allowedPricing = array_column(PricingModel::cases(), 'value');

        $fallback = false;
        $rawFilters = [];

        try {
            $rawFilters = $this->translator->translate($query, $allowedCategories, $allowedTags, $allowedPricing);
        } catch (Throwable $e) {
            $fallback = true;
            Log::warning('AI search translation failed; falling back to keyword search.', ['error' => $e->getMessage()]);
        }

        $validated = $fallback
            ? ['category' => null, 'pricing' => null, 'tags' => [], 'q' => $query]
            : $this->validate($rawFilters, $allowedCategories, $allowedTags, $allowedPricing, $query);

        // Execute strictly against real published products in DB / Meilisearch.
        if (count($validated['tags']) > 1) {
            [$items, $total] = $this->databaseSearch($validated, $page);
        } else {
            $dirFilters = array_filter([
                'q' => $validated['q'] !== '' ? $validated['q'] : null,
                'category' => $validated['category'],
                'pricing' => $validated['pricing'],
                'tag' => $validated['tags'][0] ?? null,
            ], fn ($v) => $v !== null);

            ['paginator' => $paginator] = $this->search->search($validated['q'], $dirFilters, 'relevance', $page);
            $items = $paginator->items();
            $total = $paginator->total();
        }

        $cards = ViewerVotes::mark(
            array_map(fn (Product $p) => ProductCardPresenter::card($p), $items),
            $viewer,
        );

        $urlParams = array_filter([
            'q' => $validated['q'] !== '' ? $validated['q'] : null,
            'category' => $validated['category'],
            'pricing' => $validated['pricing'],
            'tag' => $validated['tags'][0] ?? null,
        ], fn ($v) => $v !== null);

        return [
            'filters' => $validated,
            'products' => $cards,
            'total' => $total,
            'fallback' => $fallback,
            'search_url' => '/search'.($urlParams !== [] ? '?'.http_build_query($urlParams) : ''),
        ];
    }

    /**
     * Strips any unknown category, pricing, tags, or extraneous keys (e.g. invented product IDs).
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, string>  $allowedCategories
     * @param  array<string, string>  $allowedTags
     * @param  list<string>  $allowedPricing
     * @return array{category: ?string, pricing: ?string, tags: list<string>, q: string}
     */
    private function validate(array $raw, array $allowedCategories, array $allowedTags, array $allowedPricing, string $originalQuery): array
    {
        $category = is_string($raw['category'] ?? null) ? strtolower(trim($raw['category'])) : null;
        if ($category === null || ! array_key_exists($category, $allowedCategories)) {
            $category = null;
        }

        $pricing = is_string($raw['pricing'] ?? null) ? strtolower(trim($raw['pricing'])) : null;
        if ($pricing === null || ! in_array($pricing, $allowedPricing, true)) {
            $pricing = null;
        }

        $tags = [];
        if (is_array($raw['tags'] ?? null)) {
            foreach ($raw['tags'] as $t) {
                if (is_string($t)) {
                    $slug = strtolower(trim($t));
                    if (array_key_exists($slug, $allowedTags) && ! in_array($slug, $tags, true)) {
                        $tags[] = $slug;
                    }
                }
                if (count($tags) >= 5) {
                    break;
                }
            }
        }

        $q = is_string($raw['q'] ?? null) ? ProductSearch::cleanQuery($raw['q']) : '';
        if ($category === null && $pricing === null && $tags === [] && $q === '') {
            $q = $originalQuery;
        }

        return [
            'category' => $category,
            'pricing' => $pricing,
            'tags' => $tags,
            'q' => $q,
        ];
    }

    /**
     * Multi-tag DB query when AI extracts more than one valid tag.
     *
     * @param  array{category: ?string, pricing: ?string, tags: list<string>, q: string}  $filters
     * @return array{0: list<Product>, 1: int}
     */
    private function databaseSearch(array $filters, int $page): array
    {
        $query = HomeFeed::published()
            ->with(['categories:id,name,slug', 'tags:id,name,slug'])
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $like = '%'.addcslashes($filters['q'], '\\%_').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'ilike', $like)->orWhere('tagline', 'ilike', $like));
            })
            ->when($filters['category'], fn (Builder $q, string $slug) => $q->whereHas('categories', fn ($c) => $c->where('categories.slug', $slug)))
            ->when($filters['pricing'], fn (Builder $q, string $v) => $q->where('pricing_model', $v))
            ->when($filters['tags'] !== [], fn (Builder $q) => $q->whereHas('tags', fn ($t) => $t->whereIn('tags.slug', $filters['tags'])))
            ->orderByDesc('votes_count')
            ->orderByDesc('id');

        $paginator = $query->paginate(ProductSearch::PER_PAGE, ['*'], 'page', $page);

        return [$paginator->items(), $paginator->total()];
    }
}
