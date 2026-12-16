<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Catalog\Queries\ProductDirectoryQuery;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Services\ReviewListing;
use App\Domain\Identity\Services\PublicIdentity;
use App\Domain\Community\Services\ViewerVotes;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = ProductDirectoryQuery::normalizeFilters($request->query());
        $sort = ProductDirectoryQuery::normalizeSort($request->query('sort'));

        return Inertia::render('Products/Index', self::listingProps($request, $filters, $sort, url('/products')) + [
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get(['name', 'slug']),
            'sponsored' => \App\Domain\Billing\Services\SponsoredPlacementService::activeForSlot('directory', 3),
        ]);
    }

    /** Shared by the directory and category pages. */
    public static function listingProps(Request $request, array $filters, string $sort, string $baseUrl): array
    {
        $products = ProductDirectoryQuery::paginate($filters, $sort)
            ->appends($filters + ($sort !== 'recent' ? ['sort' => $sort] : []));

        $products->through(fn (Product $p) => ProductCardPresenter::card($p));
        ViewerVotes::markPaginator($products, $request->user());

        // Filtered, re-sorted or paginated-beyond-1 views are thin duplicates: noindex,follow; canonical is the base URL.
        $noindex = $filters !== [] || $sort !== 'recent' || $products->currentPage() > 1;

        return [
            'products' => $products,
            'filters' => (object) $filters,
            'sort' => $sort,
            'options' => [
                'pricing' => array_column(PricingModel::cases(), 'value'),
                'types' => array_column(ProductType::cases(), 'value'),
                'sorts' => ProductDirectoryQuery::SORTS,
            ],
            'seo' => \App\Support\Seo\SeoData::forDirectory('Browse AI and SaaS products', 'Discover and compare AI and SaaS products by category, pricing, and rating.', $baseUrl, $noindex),
        ];
    }

    public function show(Request $request, string $slug): Response
    {
        $product = HomeFeed::published()
            ->where('slug', $slug)
            ->with(['categories:id,name,slug', 'tags:id,name,slug', 'features', 'images', 'links', 'owner.profile'])
            ->firstOrFail();

        $categoryIds = $product->categories->pluck('id');

        \App\Domain\Analytics\Jobs\TrackEvent::dispatch(
            $product->id,
            \App\Domain\Analytics\Jobs\TrackEvent::PAGE_VIEW,
            \App\Domain\Analytics\Services\VisitorHasher::fromRequest($request),
            now()->toIso8601String(),
        );

        $similar = $categoryIds->isEmpty() ? collect() : HomeFeed::trendingOrder(
            HomeFeed::published()
                ->whereKeyNot($product->id)
                ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
                ->with('categories:id,name,slug'),
        )->limit(6)->get();

        $username = $product->owner?->profile?->username;

        return Inertia::render('Products/Show', [
            'product' => [
                ...ProductCardPresenter::card($product),
                'viewer_voted' => isset(ViewerVotes::votedAmong($request->user(), [$product->id])[$product->id]),
                'viewer_bookmarked' => isset(ViewerVotes::bookmarkedAmong($request->user(), [$product->id])[$product->id]),
                'description' => $product->description,
                'product_type' => $product->product_type,
                'published_at' => $product->published_at?->toIso8601String(),
                'created_at' => $product->created_at?->toIso8601String(),
                'categories' => $product->categories->map->only(['name', 'slug'])->values()->all(),
                'tags' => $product->tags->map->only(['name', 'slug'])->values()->all(),
                'features' => $product->features->map->only(['id', 'title', 'description'])->values()->all(),
                'images' => $product->images->map(fn ($i) => [
                    'id' => $i->id,
                    'url' => ProductCardPresenter::logoUrl($i->path),
                    'alt' => $i->alt,
                ])->values()->all(),
                'links' => $product->links
                    ->filter(fn ($l) => ProductCardPresenter::safeUrl($l->url) !== null)
                    ->map(fn ($l) => ['id' => $l->id, 'label' => $l->label, 'url' => $l->url, 'type' => $l->type])
                    ->values()->all(),
                'owner' => $username ? ['username' => $username, 'name' => PublicIdentity::name($product->owner)] : null,
            ],
            'similar' => ViewerVotes::mark($similar->map(fn (Product $p) => ProductCardPresenter::card($p))->values()->all(), $request->user()),
            'seo' => \App\Support\Seo\SeoData::forProduct($product, url('/products/'.$product->slug)),
            'structured_data' => \App\Support\Seo\StructuredData::product($product, url('/products/'.$product->slug)),
        ] + ReviewListing::props($product, $request->user()));
    }
}
