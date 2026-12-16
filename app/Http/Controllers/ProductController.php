<?php

namespace App\Http\Controllers;

use App\Domain\Analytics\Jobs\TrackEvent;
use App\Domain\Analytics\Services\VisitorHasher;
use App\Domain\Billing\Services\SponsoredPlacementService;
use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Catalog\Queries\ProductDirectoryQuery;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Models\ProductComment;
use App\Domain\Community\Models\ProductCommentUpvote;
use App\Domain\Community\Services\ReviewListing;
use App\Domain\Community\Services\ViewerVotes;
use App\Domain\Identity\Services\PublicIdentity;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Support\Seo\SeoData;
use App\Support\Seo\StructuredData;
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
            'sponsored' => SponsoredPlacementService::activeForSlot('directory', 3),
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
            'seo' => SeoData::forDirectory('Browse AI and SaaS products', 'Discover and compare AI and SaaS products by category, pricing, and rating.', $baseUrl, $noindex),
        ];
    }

    public function show(Request $request, string $slug): Response
    {
        $product = HomeFeed::published()
            ->where('slug', $slug)
            ->with(['categories:id,name,slug', 'tags:id,name,slug', 'features', 'images', 'links', 'owner.profile'])
            ->firstOrFail();

        $categoryIds = $product->categories->pluck('id');

        TrackEvent::dispatch(
            $product->id,
            TrackEvent::PAGE_VIEW,
            VisitorHasher::fromRequest($request),
            now()->toIso8601String(),
        );

        $similar = $categoryIds->isEmpty() ? collect() : HomeFeed::trendingOrder(
            HomeFeed::published()
                ->whereKeyNot($product->id)
                ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
                ->with('categories:id,name,slug'),
        )->limit(6)->get();

        $username = $product->owner?->profile?->username;
        $viewer = $request->user();
        $isMod = (bool) $viewer?->hasAnyRole(['moderator', 'admin', 'super_admin']);

        $rank = HomeFeed::published()->where('votes_count', '>', $product->votes_count)->count() + 1;

        $allComments = ProductComment::query()
            ->where('product_id', $product->id)
            ->whereNull('hidden_at')
            ->with('author.profile:id,user_id,username,display_name')
            ->orderByDesc('upvotes_count')
            ->orderBy('created_at')
            ->get();

        $upvotedIds = [];
        if ($viewer && $allComments->isNotEmpty()) {
            $upvotedIds = ProductCommentUpvote::query()
                ->where('user_id', $viewer->id)
                ->whereIn('comment_id', $allComments->pluck('id'))
                ->pluck('comment_id')
                ->flip()
                ->all();
        }

        $byParent = [];
        foreach ($allComments as $c) {
            $byParent[$c->parent_id ?? 0][] = $c;
        }

        $buildComments = function (int $parentId, int $depth = 0) use (&$buildComments, $byParent, $upvotedIds, $viewer, $isMod, $product): array {
            $nodes = [];
            foreach ($byParent[$parentId] ?? [] as $c) {
                $nodes[] = [
                    'id' => $c->id,
                    'parent_id' => $c->parent_id,
                    'body' => $c->body,
                    'upvotes_count' => (int) $c->upvotes_count,
                    'viewer_upvoted' => isset($upvotedIds[$c->id]),
                    'author' => $c->author ? PublicIdentity::name($c->author) : 'Deleted user',
                    'author_username' => $c->author?->profile?->username,
                    'is_maker' => $product->owner_id !== null && $c->user_id === $product->owner_id,
                    'created_at' => $c->created_at?->toIso8601String(),
                    'can_delete' => $viewer !== null && ($isMod || $c->user_id === $viewer->id),
                    'replies' => $depth < 5 ? $buildComments($c->id, $depth + 1) : [],
                ];
            }

            return $nodes;
        };

        return Inertia::render('Products/Show', [
            'product' => [
                ...ProductCardPresenter::card($product),
                'viewer_voted' => isset(ViewerVotes::votedAmong($request->user(), [$product->id])[$product->id]),
                'viewer_bookmarked' => isset(ViewerVotes::bookmarkedAmong($request->user(), [$product->id])[$product->id]),
                'description' => $product->description,
                'product_type' => $product->product_type,
                'published_at' => $product->published_at?->toIso8601String(),
                'created_at' => $product->created_at?->toIso8601String(),
                'rank' => $rank,
                'categories' => $product->categories->map->only(['name', 'slug'])->values()->all(),
                'tags' => $product->tags->map->only(['name', 'slug'])->values()->all(),
                'founders' => array_values(array_filter((array) ($product->founders ?? []))),
                'tech_stack' => array_values(array_filter((array) ($product->tech_stack ?? []))),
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
            'comments' => $buildComments(0),
            'similar' => ViewerVotes::mark($similar->map(fn (Product $p) => ProductCardPresenter::card($p))->values()->all(), $request->user()),
            'seo' => SeoData::forProduct($product, url('/products/'.$product->slug)),
            'structured_data' => StructuredData::product($product, url('/products/'.$product->slug)),
        ] + ReviewListing::props($product, $request->user()));
    }
}
