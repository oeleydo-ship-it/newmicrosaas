<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Community\Services\ViewerVotes;
use App\Domain\Catalog\Queries\ProductDirectoryQuery;
use App\Domain\Search\Services\AiSearchService;
use App\Domain\Search\Services\Highlighter;
use App\Domain\Search\Services\ProductSearch;
use App\Domain\Search\Services\SearchLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

class SearchController extends Controller
{
    public function index(Request $request, ProductSearch $search): Response
    {
        $filters = ProductDirectoryQuery::normalizeFilters($request->query());
        $q = ProductSearch::cleanQuery($filters['q'] ?? null);
        $q === '' ? $filters = array_diff_key($filters, ['q' => 1]) : $filters['q'] = $q;
        $sort = ProductSearch::normalizeSort($request->query('sort'));
        $page = ProductSearch::normalizePage($request->query('page'));

        // The no-query state (no q, no filter) lists nothing: searches are never unbounded browse-everything requests.
        $hasSearch = $filters !== [];
        $terms = Highlighter::terms($q);
        $degraded = false;

        if ($hasSearch) {
            ['paginator' => $products, 'degraded' => $degraded] = $search->search($q, $filters, $sort, $page);
            $products->withPath(url('/search'))->appends($filters + ($sort !== 'relevance' ? ['sort' => $sort] : []));

            if ($page === 1 && $q !== '') {
                SearchLogger::log($request->user()?->id, $q, $products->total());
            }
        } else {
            $products = new LengthAwarePaginator([], 0, ProductSearch::PER_PAGE, 1, ['path' => url('/search')]);
        }

        $products->through(fn (Product $p) => ProductCardPresenter::card($p) + [
            'highlight' => [
                'name' => Highlighter::ranges($p->name, $terms),
                'tagline' => Highlighter::ranges($p->tagline, $terms),
            ],
        ]);

        ViewerVotes::markPaginator($products, $request->user());

        return Inertia::render('Search', [
            'products' => $products,
            'filters' => (object) $filters,
            'sort' => $sort,
            'degraded' => $degraded,
            'hasSearch' => $hasSearch,
            'options' => [
                'pricing' => array_column(PricingModel::cases(), 'value'),
                'types' => array_column(ProductType::cases(), 'value'),
                'sorts' => ProductSearch::SORTS,
            ],
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get(['name', 'slug']),
            'popular' => SearchLogger::popularOrDefault(),
            'recent' => ($uid = $request->user()?->id) ? SearchLogger::recent($uid) : [],
            'seo' => ['canonical' => url('/search'), 'noindex' => true],
        ]);
    }

    public function suggest(Request $request, ProductSearch $search): JsonResponse
    {
        $q = ProductSearch::cleanQuery($request->query('q'));
        $terms = Highlighter::terms($q);

        $suggestions = array_map(fn (Product $p) => [
            'name' => $p->name,
            'slug' => $p->slug,
            'tagline' => $p->tagline,
            'category' => $p->categories->first()?->name,
            'highlight' => ['name' => Highlighter::ranges($p->name, $terms)],
        ], $search->suggest($q));

        return response()->json(['suggestions' => $suggestions]);
    }

    public function recent(Request $request): JsonResponse
    {
        return response()->json(['recent' => SearchLogger::recent($request->user()->id)]);
    }

    public function clearRecent(Request $request): RedirectResponse|JsonResponse
    {
        SearchLogger::clearRecent($request->user()->id);

        return $request->expectsJson() ? response()->json(['recent' => []]) : back();
    }

    public function aiSearch(Request $request, AiSearchService $aiSearch): JsonResponse
    {
        if (! AiSearchService::isEnabled()) {
            return response()->json(['message' => 'AI search is disabled.'], 404);
        }

        $validated = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json(
            $aiSearch->search($validated['query'], $request->user(), (int) ($validated['page'] ?? 1)),
        );
    }
}
