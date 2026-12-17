<?php

namespace App\Http\Controllers\Owner;

use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Community\Models\Review;
use App\Domain\Identity\Services\PublicIdentity;
use App\Domain\Owner\Actions\UpdateOwnedProduct;
use App\Domain\Owner\Models\ProductEditRequest;
use App\Domain\Owner\Models\ProductOwner;
use App\Domain\Owner\Models\ProductUpdate;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Product Owner dashboard: overview, owned products & editing, scoped analytics, reviews, updates, team and settings.
 * Every query is strictly scoped to products owned by the signed-in verified user.
 */
class DashboardController extends Controller
{
    /** @return list<int> */
    private function ownedProductIds(User $user): array
    {
        $primary = Product::query()->where('owner_id', $user->id)->pluck('id')->all();
        $team = ProductOwner::query()->where('user_id', $user->id)->pluck('product_id')->all();

        return array_values(array_unique(array_map('intval', array_merge($primary, $team))));
    }

    private function assertOwns(User $user, Product $product): void
    {
        if (! in_array($product->id, $this->ownedProductIds($user), true)) {
            abort(403);
        }
    }

    public function overview(Request $request): Response
    {
        $user = $request->user();
        $ids = $this->ownedProductIds($user);

        $totals = $ids !== []
            ? DB::table('analytics_daily_aggregates')
                ->whereIn('product_id', $ids)
                ->whereDate('date', '>=', now('UTC')->subDays(30)->toDateString())
                ->selectRaw('coalesce(sum(views), 0)::int as views, coalesce(sum(unique_visitors), 0)::int as unique_visitors, coalesce(sum(outbound_clicks), 0)::int as clicks')
                ->first()
            : null;

        $reviewsCount = $ids !== [] ? Review::query()->visible()->whereIn('product_id', $ids)->count() : 0;
        $pendingEdits = $ids !== [] ? ProductEditRequest::query()->whereIn('product_id', $ids)->where('status', 'pending')->count() : 0;

        return Inertia::render('Owner/Overview', [
            'stats' => [
                'products' => count($ids),
                'views_30d' => (int) ($totals->views ?? 0),
                'unique_visitors_30d' => (int) ($totals->unique_visitors ?? 0),
                'clicks_30d' => (int) ($totals->clicks ?? 0),
                'reviews' => $reviewsCount,
                'pending_edits' => $pendingEdits,
            ],
        ]);
    }

    public function products(Request $request): Response
    {
        $user = $request->user();
        $ids = $this->ownedProductIds($user);

        $products = Product::query()
            ->whereIn('id', $ids)
            ->with('images')
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) {
                $firstImage = $p->images->sortBy('sort_order')->first();

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'tagline' => $p->tagline ?? '',
                    'description' => $p->description ?? '',
                    'website_url' => $p->website_url ?? '',
                    'pricing_model' => $p->pricing_model,
                    'product_type' => $p->product_type,
                    'status' => $p->status->value,
                    'logo_url' => ProductCardPresenter::logoUrl($p->logo_path),
                    'screenshot_url' => ProductCardPresenter::logoUrl($firstImage?->path),
                    'images' => $p->images->sortBy('sort_order')->values()->map(fn ($img) => [
                        'id' => $img->id,
                        'url' => ProductCardPresenter::logoUrl($img->path),
                        'alt' => $img->alt,
                    ])->all(),
                    'pending_edits' => ProductEditRequest::query()
                        ->where('product_id', $p->id)
                        ->where('status', 'pending')
                        ->latest('id')
                        ->get(['id', 'proposed_changes', 'created_at'])
                        ->all(),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Owner/Products', [
            'products' => $products,
            'options' => [
                'pricing' => array_column(PricingModel::cases(), 'value'),
                'types' => array_column(ProductType::cases(), 'value'),
            ],
        ]);
    }

    public function updateProduct(Request $request, Product $product, UpdateOwnedProduct $updater): RedirectResponse
    {
        $this->assertOwns($request->user(), $product);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'website_url' => ['sometimes', 'url', 'max:255'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'pricing_model' => ['sometimes', 'string', Rule::in(array_column(PricingModel::cases(), 'value'))],
            'product_type' => ['sometimes', 'string', Rule::in(array_column(ProductType::cases(), 'value'))],
        ]);

        $outcome = $updater->handle($request->user(), $product, $validated);

        $message = match (true) {
            $outcome['immediate_applied'] && $outcome['moderation_required'] => 'Details saved. Name/URL changes were sent for moderator review.',
            $outcome['moderation_required'] => 'Name/URL changes were submitted for moderator review.',
            $outcome['immediate_applied'] => 'Product updated.',
            default => 'No changes detected.',
        };

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => $message, 'variant' => 'success']);
    }

    public function uploadAsset(
        \App\Http\Requests\Submission\UploadAssetRequest $request,
        Product $product,
        string $slot,
        \App\Domain\Catalog\Actions\UploadProductAsset $upload,
    ): \Illuminate\Http\JsonResponse|RedirectResponse {
        $this->assertOwns($request->user(), $product);
        $stored = $upload->handle($request->user(), $product, $slot, $request->file('file'));

        if ($request->wantsJson()) {
            return response()->json([
                'id' => $stored['id'],
                'url' => $stored['url'],
                'alt' => $stored['alt'],
                'message' => match ($slot) {
                    'logo' => 'Logo updated.',
                    'gallery' => 'Screenshot added to gallery.',
                    default => 'Screenshot updated.',
                },
            ]);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => ($slot === 'logo' ? 'Logo' : 'Screenshot').' updated.', 'variant' => 'success']);
    }

    public function destroyImage(
        Request $request,
        Product $product,
        \App\Domain\Catalog\Models\ProductImage $image,
        \App\Domain\Catalog\Actions\UploadProductAsset $upload,
    ): \Illuminate\Http\JsonResponse|RedirectResponse {
        $this->assertOwns($request->user(), $product);
        $upload->deleteImage($request->user(), $product, $image);

        if ($request->wantsJson()) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Screenshot removed.', 'variant' => 'success']);
    }

    public function analytics(Request $request): Response
    {
        $user = $request->user();
        $ids = $this->ownedProductIds($user);

        $ownedProducts = Product::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $selectedSlug = $request->query('product');
        $filterIds = $ids;
        if (is_string($selectedSlug) && $selectedSlug !== '') {
            $target = Product::query()->where('slug', $selectedSlug)->firstOrFail();
            if (! in_array($target->id, $ids, true)) {
                abort(403);
            }
            $filterIds = [$target->id];
        }

        $daily = $filterIds !== []
            ? DB::table('analytics_daily_aggregates')
                ->whereIn('product_id', $filterIds)
                ->whereDate('date', '>=', now('UTC')->subDays(30)->toDateString())
                ->selectRaw('date, sum(views)::int as views, sum(unique_visitors)::int as unique_visitors, sum(outbound_clicks)::int as outbound_clicks')
                ->groupBy('date')
                ->orderBy('date')
                ->get()
                ->map(fn ($r) => [
                    'date' => (string) $r->date,
                    'views' => (int) $r->views,
                    'unique_visitors' => (int) $r->unique_visitors,
                    'outbound_clicks' => (int) $r->outbound_clicks,
                ])
                ->values()
                ->all()
            : [];

        $totals = [
            'views' => array_sum(array_column($daily, 'views')),
            'unique_visitors' => array_sum(array_column($daily, 'unique_visitors')),
            'outbound_clicks' => array_sum(array_column($daily, 'outbound_clicks')),
        ];

        return Inertia::render('Owner/Analytics', [
            'products' => $ownedProducts->map->only(['id', 'name', 'slug'])->values()->all(),
            'selected_slug' => is_string($selectedSlug) ? $selectedSlug : null,
            'totals' => $totals,
            'daily' => $daily,
        ]);
    }

    public function reviews(Request $request): Response
    {
        $ids = $this->ownedProductIds($request->user());

        $reviews = $ids !== []
            ? Review::query()
                ->visible()
                ->whereIn('product_id', $ids)
                ->with(['product:id,name,slug', 'user.profile'])
                ->latest('id')
                ->paginate(15)
                ->through(fn (Review $r) => [
                    'id' => $r->id,
                    'rating' => $r->rating,
                    'title' => $r->title,
                    'body' => $r->body,
                    'owner_response' => $r->owner_response,
                    'author' => PublicIdentity::name($r->user),
                    'created_at' => $r->created_at?->toIso8601String(),
                    'product' => ['name' => $r->product->name, 'slug' => $r->product->slug],
                ])
            : ['data' => [], 'links' => [], 'total' => 0];

        return Inertia::render('Owner/Reviews', ['reviews' => $reviews]);
    }

    public function updates(Request $request): Response
    {
        $ids = $this->ownedProductIds($request->user());
        $products = Product::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'slug']);

        $updates = $ids !== []
            ? ProductUpdate::query()
                ->whereIn('product_id', $ids)
                ->with('product:id,name,slug')
                ->latest('published_at')
                ->latest('id')
                ->get()
                ->map(fn (ProductUpdate $u) => [
                    'id' => $u->id,
                    'title' => $u->title,
                    'body' => $u->body,
                    'version' => $u->version,
                    'published_at' => $u->published_at?->toIso8601String(),
                    'product' => ['id' => $u->product->id, 'name' => $u->product->name, 'slug' => $u->product->slug],
                ])
                ->values()
                ->all()
            : [];

        return Inertia::render('Owner/Updates', [
            'products' => $products->map->only(['id', 'name', 'slug'])->values()->all(),
            'updates' => $updates,
        ]);
    }

    public function storeUpdate(Request $request, Product $product): RedirectResponse
    {
        $this->assertOwns($request->user(), $product);

        $validated = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
            'version' => ['nullable', 'string', 'max:40'],
        ]);

        ProductUpdate::query()->create([
            'product_id' => $product->id,
            'user_id' => $request->user()->id,
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
            'version' => isset($validated['version']) && trim($validated['version']) !== '' ? trim($validated['version']) : null,
            'published_at' => now(),
        ]);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Product update published.', 'variant' => 'success']);
    }

    public function destroyUpdate(Request $request, ProductUpdate $update): RedirectResponse
    {
        $update->load('product');
        $this->assertOwns($request->user(), $update->product);
        $update->delete();

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Product update deleted.', 'variant' => 'success']);
    }

    public function team(Request $request): Response
    {
        $ids = $this->ownedProductIds($request->user());
        $products = Product::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'slug']);

        $members = $ids !== []
            ? ProductOwner::query()
                ->whereIn('product_id', $ids)
                ->with(['product:id,name,slug', 'user.profile'])
                ->get()
                ->map(fn (ProductOwner $m) => [
                    'id' => $m->id,
                    'role' => $m->role,
                    'user_id' => $m->user_id,
                    'name' => PublicIdentity::name($m->user),
                    'username' => PublicIdentity::username($m->user),
                    'product' => ['id' => $m->product->id, 'name' => $m->product->name, 'slug' => $m->product->slug],
                ])
                ->values()
                ->all()
            : [];

        return Inertia::render('Owner/Team', [
            'products' => $products->map->only(['id', 'name', 'slug'])->values()->all(),
            'members' => $members,
        ]);
    }

    public function settings(Request $request): Response
    {
        $ids = $this->ownedProductIds($request->user());

        return Inertia::render('Owner/Settings', [
            'owned_count' => count($ids),
            'retention_days' => \App\Domain\Analytics\Actions\PruneAnalytics::retentionDays(),
        ]);
    }
}
