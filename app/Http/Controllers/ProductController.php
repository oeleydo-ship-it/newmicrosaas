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
use App\Domain\Discovery\Services\AlternativeTools;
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
                'badges' => \App\Domain\Catalog\Support\FounderBadges::options(),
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

        $visitorHash = VisitorHasher::fromRequest($request);

        TrackEvent::dispatch(
            $product->id,
            TrackEvent::PAGE_VIEW,
            $visitorHash,
            now()->toIso8601String(),
        );

        if (\Illuminate\Support\Facades\Cache::add("product:view:{$product->id}:{$visitorHash}", 1, 900)) {
            $product->incrementQuietly('views_count');
            $product->views_count = (int) $product->views_count + 1;
            HomeFeed::forget();
        }

        $similar = $categoryIds->isEmpty() ? collect() : HomeFeed::trendingOrder(
            HomeFeed::published()
                ->whereKeyNot($product->id)
                ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
                ->with('categories:id,name,slug'),
        )->limit(6)->get();

        $username = $product->owner?->profile?->username;
        $viewer = $request->user();
        $isMod = (bool) $viewer?->hasAnyRole(['moderator', 'admin', 'super_admin']);

        $myScore = ((int) $product->votes_count * 10) + ((int) ($product->outbound_clicks_count ?? 0) * 3) + (int) ($product->views_count ?? 0);
        $rank = HomeFeed::published()
            ->whereRaw('(votes_count * 10 + outbound_clicks_count * 3 + views_count) > ?', [$myScore])
            ->count() + 1;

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

        $canPostChangelog = $viewer !== null && (
            $viewer->hasAnyRole(['admin', 'super_admin'])
            || $product->owner_id === $viewer->id
            || $product->submitted_by === $viewer->id
        );

        $changelogs = $product->changelogs()
            ->with('author:id,name')
            ->limit(30)
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'version' => $c->version,
                'title' => $c->title,
                'body' => $c->body,
                'author' => $c->author?->name ?? 'Maker',
                'created_at' => $c->created_at?->toIso8601String(),
                'can_delete' => $canPostChangelog,
            ])
            ->values()
            ->all();

        $linkedThread = null;
        if ($product->forum_thread_id !== null) {
            $thread = \App\Domain\Forum\Models\ForumPost::query()
                ->whereKey($product->forum_thread_id)
                ->whereNull('hidden_at')
                ->with('topic:id,name,slug')
                ->first();

            if ($thread !== null) {
                $threadComments = \App\Domain\Forum\Models\ForumComment::query()
                    ->where('post_id', $thread->id)
                    ->whereNull('hidden_at')
                    ->with(['author:id,name', 'author.profile:id,user_id,username,display_name'])
                    ->orderByDesc('score')
                    ->orderBy('created_at')
                    ->get();

                $tcByParent = [];
                foreach ($threadComments as $tc) {
                    $tcByParent[$tc->parent_id ?? 0][] = $tc;
                }
                $buildThreadTree = function (int $parentId, int $depth = 0) use (&$buildThreadTree, $tcByParent): array {
                    $nodes = [];
                    foreach ($tcByParent[$parentId] ?? [] as $tc) {
                        $nodes[] = [
                            'id' => $tc->id,
                            'parent_id' => $tc->parent_id,
                            // Forum comments are rich text; this preview shows them as plain text.
                            'body' => \App\Domain\Forum\Support\ForumBody::plainText((string) $tc->body),
                            'score' => (int) $tc->score,
                            'author' => $tc->author ? PublicIdentity::name($tc->author) : 'Deleted user',
                            'author_username' => $tc->author?->profile?->username,
                            'created_at' => $tc->created_at?->toIso8601String(),
                            'replies' => $depth < 4 ? $buildThreadTree($tc->id, $depth + 1) : [],
                        ];
                    }

                    return $nodes;
                };

                $linkedThread = [
                    'id' => $thread->id,
                    'slug' => $thread->slug,
                    'title' => $thread->title,
                    'score' => (int) $thread->score,
                    'comments_count' => (int) $thread->comments_count,
                    'is_locked' => (bool) $thread->is_locked,
                    'topic' => $thread->topic ? ['name' => $thread->topic->name, 'slug' => $thread->topic->slug] : null,
                    'url' => "/forum/{$thread->slug}",
                    'reply_url' => "/forum/{$thread->slug}/comments",
                    'comments' => $buildThreadTree(0),
                ];
            }
        }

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
                'indie_tags' => array_values(array_filter((array) ($product->indie_tags ?? []))),
                'alternatives_to' => array_values(array_filter((array) ($product->alternatives_to ?? []))),
                'alternative_links' => AlternativeTools::links((array) ($product->alternatives_to ?? [])),
                // This product's own "Best X Alternatives" page, once other products name it.
                'tool_page' => AlternativeTools::all()[$product->slug]['slug'] ?? null,
                'is_unique' => (bool) $product->is_unique,
                'uptime' => self::publicUptime($product),
                'starting_price' => $product->starting_price,
                'affiliate_commission' => $product->affiliate_commission,
                'last_verified_at' => $product->last_verified_at?->toIso8601String(),
                'backlink_verified_at' => $product->backlink_verified_at?->toIso8601String(),
                'dofollow_enabled' => (bool) $product->dofollow_enabled,
                'badge_svg_url' => url("/badge/{$product->slug}.svg"),
                'og_card_url' => url("/og/products/{$product->slug}.png"),
                'status_badges' => array_values(array_filter((array) ($product->status_badges ?? []))),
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
            'changelogs' => $changelogs,
            'can_post_changelog' => $canPostChangelog,
            'gallery_upload_url' => $viewer !== null && ($isMod || $product->owner_id === $viewer->id || $product->submitted_by === $viewer->id)
                ? ($viewer->hasAnyRole(['admin', 'super_admin'])
                    ? "/admin/products/{$product->id}/assets/gallery"
                    : "/owner/products/{$product->id}/assets/gallery")
                : null,
            'delete_image_base_url' => $viewer !== null && ($isMod || $product->owner_id === $viewer->id || $product->submitted_by === $viewer->id)
                ? ($viewer->hasAnyRole(['admin', 'super_admin'])
                    ? "/admin/products/{$product->id}/images"
                    : "/owner/products/{$product->id}/images")
                : null,
            'linked_forum_thread' => $linkedThread,
            'comments' => $buildComments(0),
            'similar' => ViewerVotes::mark($similar->map(fn (Product $p) => ProductCardPresenter::card($p))->values()->all(), $request->user()),
            'seo' => SeoData::forProduct($product, url('/products/'.$product->slug)) + [
                'breadcrumbs' => array_values(array_filter([
                    ['name' => 'Home', 'url' => '/'],
                    ($cat = $product->categories->first()) ? ['name' => $cat->name, 'url' => '/categories/'.$cat->slug] : ['name' => 'Products', 'url' => '/products'],
                    ['name' => $product->name, 'url' => '/products/'.$product->slug],
                ])),
            ],
            'structured_data' => StructuredData::product($product, url('/products/'.$product->slug)),
        ] + ReviewListing::props($product, $request->user()));
    }

    /** Public uptime badge: only while the monitor is on and the owner's plan includes monitoring. */
    private static function publicUptime(\App\Domain\Catalog\Models\Product $product): ?array
    {
        $monitor = \App\Domain\Monitoring\Models\UptimeMonitor::query()
            ->where('product_id', $product->id)
            ->where('enabled', true)
            ->whereNotNull('last_checked_at')
            ->first();
        if ($monitor === null || ! app(\App\Domain\Billing\Services\PlanFeatures::class)->forProduct($product)['uptime_monitoring']) {
            return null;
        }

        return [
            'status' => $monitor->status,
            'uptime_30d' => $monitor->uptimeSince(now()->subDays(30)),
            'last_checked_at' => $monitor->last_checked_at?->toIso8601String(),
        ];
    }
}
