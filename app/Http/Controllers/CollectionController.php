<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Community\Services\ViewerVotes;
use App\Domain\Discovery\Models\ProductCollection;
use App\Domain\Identity\Services\PublicIdentity;
use App\Support\Seo\PageTitle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Public & private ordered product collections. Private collections return 404 to non-owners/non-admins. */
class CollectionController extends Controller
{
    public function index(Request $request): Response
    {
        $viewer = $request->user();

        $publicCollections = ProductCollection::query()
            ->where('is_public', true)
            ->with(['user.profile'])
            ->withCount(['products' => fn ($q) => $q->where('status', ProductStatus::Published->value)])
            ->orderByDesc('is_featured')
            ->orderByDesc('updated_at')
            ->paginate((int) config('discovery.collections.per_page', 18))
            ->through(fn (ProductCollection $c) => $this->presentSummary($c));

        $mine = $viewer !== null
            ? ProductCollection::query()
                ->where('user_id', $viewer->id)
                ->with(['user.profile'])
                ->withCount(['products' => fn ($q) => $q->where('status', ProductStatus::Published->value)])
                ->orderByDesc('updated_at')
                ->get()
                ->map(fn (ProductCollection $c) => $this->presentSummary($c))
                ->values()
                ->all()
            : [];

        return Inertia::render('Collections/Index', [
            'collections' => $publicCollections,
            'mine' => $mine,
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $collection = ProductCollection::query()
            ->where('slug', $slug)
            ->with('user.profile')
            ->firstOrFail();

        // Private collections return 404 (not 403) to guests and other users so slugs are not enumerable.
        if (! Gate::allows('view', $collection)) {
            abort(404);
        }

        $products = $collection->products()
            ->where('status', ProductStatus::Published->value)
            ->with('categories:id,name,slug')
            ->get();

        $cards = ViewerVotes::mark(
            $products->map(function (Product $p) {
                $card = ProductCardPresenter::card($p);
                $card['position'] = (int) $p->pivot->position;
                $card['note'] = $p->pivot->note;

                return $card;
            })->values()->all(),
            $request->user(),
        );

        $viewer = $request->user();

        return Inertia::render('Collections/Show', [
            'collection' => [
                'id' => $collection->id,
                'name' => $collection->name,
                'slug' => $collection->slug,
                'description' => $collection->description,
                'is_public' => $collection->is_public,
                'author' => PublicIdentity::name($collection->user),
                'author_username' => PublicIdentity::username($collection->user),
                'can_edit' => $viewer !== null && $viewer->can('update', $collection),
                'updated_at' => $collection->updated_at?->toIso8601String(),
            ],
            'products' => $cards,
            'seo' => array_filter([
                'title' => PageTitle::extend(PageTitle::fit($collection->name), $collection->description ?: 'Curated AI & SaaS products'),
                'description' => $collection->description,
                'canonical' => url("/collections/{$collection->slug}"),
                'noindex' => ! $collection->is_public,
            ], fn ($v) => $v !== null),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Collections/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_public' => ['sometimes', 'boolean'],
        ]);

        $base = Str::slug($validated['name']) ?: 'collection';
        $slug = $base;
        while (ProductCollection::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(5));
        }

        $collection = ProductCollection::query()->create([
            'user_id' => $request->user()->id,
            'name' => trim($validated['name']),
            'slug' => $slug,
            'description' => isset($validated['description']) && trim($validated['description']) !== '' ? trim($validated['description']) : null,
            'is_public' => (bool) ($validated['is_public'] ?? true),
        ]);

        return redirect()
            ->route('collections.show', ['slug' => $collection->slug])
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Collection created.', 'variant' => 'success']);
    }

    public function edit(Request $request, string $slug): Response
    {
        $collection = ProductCollection::query()->where('slug', $slug)->firstOrFail();
        Gate::authorize('update', $collection);

        $items = $collection->products()
            ->where('status', ProductStatus::Published->value)
            ->get(['products.id', 'products.name', 'products.slug', 'products.tagline'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'tagline' => $p->tagline,
                'position' => (int) $p->pivot->position,
            ])
            ->values()
            ->all();

        $available = Product::query()
            ->where('status', ProductStatus::Published->value)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'slug'])
            ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'slug' => $p->slug])
            ->values()
            ->all();

        return Inertia::render('Collections/Edit', [
            'collection' => [
                'id' => $collection->id,
                'name' => $collection->name,
                'slug' => $collection->slug,
                'description' => $collection->description,
                'is_public' => $collection->is_public,
            ],
            'items' => $items,
            'available_products' => $available,
        ]);
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        $collection = ProductCollection::query()->where('slug', $slug)->firstOrFail();
        Gate::authorize('update', $collection);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_public' => ['sometimes', 'boolean'],
        ]);

        $collection->forceFill([
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) && trim($validated['description']) !== '' ? trim($validated['description']) : null,
            'is_public' => (bool) ($validated['is_public'] ?? $collection->is_public),
        ])->save();

        return redirect()
            ->route('collections.show', ['slug' => $collection->slug])
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Collection updated.', 'variant' => 'success']);
    }

    public function destroy(string $slug): RedirectResponse
    {
        $collection = ProductCollection::query()->where('slug', $slug)->firstOrFail();
        Gate::authorize('delete', $collection);
        $collection->delete();

        return redirect()
            ->route('collections.index')
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Collection deleted.', 'variant' => 'success']);
    }

    public function addProduct(Request $request, string $slug): RedirectResponse|JsonResponse
    {
        $collection = ProductCollection::query()->where('slug', $slug)->firstOrFail();
        Gate::authorize('update', $collection);

        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'note' => ['nullable', 'string', 'max:280'],
        ]);

        $product = Product::query()
            ->where('id', (int) $validated['product_id'])
            ->where('status', ProductStatus::Published->value)
            ->firstOrFail();

        $max = (int) config('discovery.collections.max_products', 100);
        DB::transaction(function () use ($collection, $product, $validated, $max) {
            $exists = DB::table('collection_products')
                ->where('collection_id', $collection->id)
                ->where('product_id', $product->id)
                ->exists();

            if ($exists) {
                return;
            }

            $count = DB::table('collection_products')->where('collection_id', $collection->id)->count();
            if ($count >= $max) {
                abort(422, "A collection may hold at most {$max} products.");
            }

            $nextPos = ((int) (DB::table('collection_products')->where('collection_id', $collection->id)->max('position') ?? -1)) + 1;

            DB::table('collection_products')->insert([
                'collection_id' => $collection->id,
                'product_id' => $product->id,
                'position' => $nextPos,
                'note' => isset($validated['note']) ? trim($validated['note']) : null,
                'created_at' => now(),
            ]);
        });

        if ($request->expectsJson()) {
            return response()->json(['added' => true], 201);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Product added to collection.', 'variant' => 'success']);
    }

    public function removeProduct(Request $request, string $slug, Product $product): RedirectResponse|JsonResponse
    {
        $collection = ProductCollection::query()->where('slug', $slug)->firstOrFail();
        Gate::authorize('update', $collection);

        DB::table('collection_products')
            ->where('collection_id', $collection->id)
            ->where('product_id', $product->id)
            ->delete();

        if ($request->expectsJson()) {
            return response()->json(['removed' => true]);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Product removed from collection.', 'variant' => 'success']);
    }

    public function reorder(Request $request, string $slug): RedirectResponse|JsonResponse
    {
        $collection = ProductCollection::query()->where('slug', $slug)->firstOrFail();
        Gate::authorize('update', $collection);

        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer'],
        ]);

        $orderedIds = array_values(array_unique(array_map('intval', $validated['product_ids'])));

        DB::transaction(function () use ($collection, $orderedIds) {
            foreach ($orderedIds as $position => $productId) {
                DB::table('collection_products')
                    ->where('collection_id', $collection->id)
                    ->where('product_id', $productId)
                    ->update(['position' => $position]);
            }
            $collection->touch();
        });

        if ($request->expectsJson()) {
            return response()->json(['reordered' => true]);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Order saved.', 'variant' => 'success']);
    }

    /** @return array<string, mixed> */
    private function presentSummary(ProductCollection $c): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'slug' => $c->slug,
            'description' => $c->description,
            'is_public' => $c->is_public,
            'is_featured' => $c->is_featured,
            'products_count' => (int) ($c->products_count ?? 0),
            'author' => PublicIdentity::name($c->user),
            'author_username' => PublicIdentity::username($c->user),
        ];
    }
}
