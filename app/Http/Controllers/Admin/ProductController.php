<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Catalog\Actions\ApproveProduct;
use App\Domain\Catalog\Actions\CreateProduct;
use App\Domain\Catalog\Actions\FeatureProduct;
use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Actions\RejectProduct;
use App\Domain\Catalog\Actions\SuspendProduct;
use App\Domain\Catalog\Actions\UnfeatureProduct;
use App\Domain\Catalog\Actions\UnsuspendProduct;
use App\Domain\Catalog\Actions\UpdateProduct;
use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Submission\Actions\ApproveSubmission;
use App\Domain\Submission\Actions\RejectSubmission;
use App\Domain\Submission\Models\Submission;
use App\Http\Requests\Admin\ProductRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends AdminController
{
    private const PER_PAGE = 25;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Product::class);

        $status = ProductStatus::tryFrom((string) $request->query('status'));
        $q = trim((string) $request->query('q', ''));

        $products = Product::query()
            ->select(['id', 'name', 'slug', 'tagline', 'status', 'is_featured', 'published_at', 'updated_at', 'submitted_by'])
            ->when($status, fn ($query) => $query->where('status', $status->value))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.addcslashes(mb_substr($q, 0, 100), '%_\\').'%';
                $query->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('slug', 'ilike', $like));
            })
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'tagline' => $p->tagline,
                'status' => $p->status->value,
                'is_featured' => $p->is_featured,
                // Nobody decides on their own submission (403 server side); the UI hides the actions to match.
                'is_own_submission' => $p->submitted_by !== null && $p->submitted_by === $request->user()->id && ! $request->user()->hasRole(\App\Domain\Identity\Models\Role::SUPER_ADMIN),
                'published_at' => $p->published_at?->toIso8601String(),
                'updated_at' => $p->updated_at?->toIso8601String(),
            ]);

        $user = $request->user();
        $blank = new Product;

        return Inertia::render('Admin/Products/Index', [
            'products' => $products,
            'filters' => ['q' => $q, 'status' => $status?->value ?? ''],
            'statuses' => array_column(ProductStatus::cases(), 'value'),
            'can' => [
                'create' => $user->can('create', Product::class),
                'update' => $user->can('update', $blank),
                'feature' => $user->can('feature', $blank),
                'merge' => $user->can('merge', $blank),
                'moderate' => $user->can('approve', $blank),
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Product::class);

        return Inertia::render('Admin/Products/Create', $this->formOptions());
    }

    public function store(ProductRequest $request, CreateProduct $create): RedirectResponse
    {
        $this->authorize('create', Product::class);
        $product = $create->handle($request->user(), $request->validated());

        return $this->toast(redirect()->route('admin.products.edit', $product), 'Product created.');
    }

    public function edit(Product $product): Response
    {
        $this->authorize('update', $product);
        $product->load(['categories:id', 'tags:id', 'features', 'images']);
        $firstImage = $product->images->sortBy('sort_order')->first();

        return Inertia::render('Admin/Products/Edit', $this->formOptions() + [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'tagline' => $product->tagline,
                'description' => $product->description,
                'website_url' => $product->website_url,
                'pricing_model' => $product->pricing_model,
                'product_type' => $product->product_type,
                'status' => $product->status->value,
                'is_featured' => $product->is_featured,
                'logo_url' => \App\Domain\Catalog\Presenters\ProductCardPresenter::logoUrl($product->logo_path),
                'screenshot_url' => \App\Domain\Catalog\Presenters\ProductCardPresenter::logoUrl($firstImage?->path),
                'images' => $product->images->sortBy('sort_order')->values()->map(fn ($img) => [
                    'id' => $img->id,
                    'url' => \App\Domain\Catalog\Presenters\ProductCardPresenter::logoUrl($img->path),
                    'alt' => $img->alt,
                ])->all(),
                'categories' => $product->categories->pluck('id')->all(),
                'tags' => $product->tags->pluck('id')->all(),
                'features' => $product->features->map->only(['id', 'title', 'description'])->values()->all(),
            ],
        ]);
    }

    public function uploadAsset(
        \App\Http\Requests\Submission\UploadAssetRequest $request,
        Product $product,
        string $slot,
        \App\Domain\Catalog\Actions\UploadProductAsset $upload,
    ): JsonResponse|RedirectResponse {
        $this->authorize('update', $product);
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

        return $this->toast(redirect()->route('admin.products.edit', $product), ($slot === 'logo' ? 'Logo' : 'Screenshot').' updated.');
    }

    public function destroyImage(
        Request $request,
        Product $product,
        \App\Domain\Catalog\Models\ProductImage $image,
        \App\Domain\Catalog\Actions\UploadProductAsset $upload,
    ): JsonResponse|RedirectResponse {
        $this->authorize('update', $product);
        $upload->deleteImage($request->user(), $product, $image);

        if ($request->wantsJson()) {
            return response()->json(['deleted' => true]);
        }

        return $this->toast(redirect()->route('admin.products.edit', $product), 'Screenshot removed.');
    }

    public function update(ProductRequest $request, Product $product, UpdateProduct $update): RedirectResponse
    {
        $this->authorize('update', $product);
        $update->handle($request->user(), $product, $request->validated());

        return $this->toast(redirect()->route('admin.products.edit', $product), 'Product saved.');
    }

    public function approve(Request $request, Product $product, ApproveProduct $action): RedirectResponse
    {
        $this->authorize('approve', $product);
        // A product that came from a submission is approved through ApproveSubmission: ONE path, ONE notification.
        $submission = Submission::query()->where('product_id', $product->id)->first();
        if ($submission !== null) {
            $outcome = app(ApproveSubmission::class)->handle($request->user(), $submission);

            return $outcome->applied ? $this->toast(back(), "Approved \"{$product->name}\".") : $this->toast(back(), 'Already approved. Nothing changed.', 'default');
        }
        $action->handle($request->user(), $product);

        return $this->toast(back(), "Approved \"{$product->name}\".");
    }

    public function reject(Request $request, Product $product, RejectProduct $action): RedirectResponse
    {
        $this->authorize('reject', $product);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $submission = Submission::query()->where('product_id', $product->id)->first();
        if ($submission !== null) {
            $outcome = app(RejectSubmission::class)->handle($request->user(), $submission, $data['reason']);

            return $outcome->applied ? $this->toast(back(), "Rejected \"{$product->name}\".") : $this->toast(back(), 'Already rejected. Nothing changed.', 'default');
        }
        $action->handle($request->user(), $product, $data['reason']);

        return $this->toast(back(), "Rejected \"{$product->name}\".");
    }

    public function suspend(Request $request, Product $product, SuspendProduct $action): RedirectResponse
    {
        $this->authorize('suspend', $product);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $action->handle($request->user(), $product, $data['reason']);

        return $this->toast(back(), "Suspended \"{$product->name}\".");
    }

    public function unsuspend(Request $request, Product $product, UnsuspendProduct $action): RedirectResponse
    {
        $this->authorize('unsuspend', $product);
        $action->handle($request->user(), $product);

        return $this->toast(back(), "Unsuspended \"{$product->name}\".");
    }

    public function feature(Request $request, Product $product, FeatureProduct $action): RedirectResponse
    {
        $this->authorize('feature', $product);
        $action->handle($request->user(), $product);

        return $this->toast(back(), "Featured \"{$product->name}\".");
    }

    public function unfeature(Request $request, Product $product, UnfeatureProduct $action): RedirectResponse
    {
        $this->authorize('feature', $product);
        $action->handle($request->user(), $product);

        return $this->toast(back(), "Removed \"{$product->name}\" from featured.");
    }

    /** Merge THIS product (the duplicate) into the product identified by keep_slug. */
    public function merge(Request $request, Product $product, MergeProducts $action): RedirectResponse
    {
        $this->authorize('merge', $product);
        $data = $request->validate([
            'keep_slug' => ['required', 'string', 'max:200', Rule::exists('products', 'slug')->whereNull('deleted_at'), Rule::notIn([$product->slug])],
        ]);

        $keep = Product::query()->where('slug', $data['keep_slug'])->firstOrFail();
        $action->handle($request->user(), $keep, $product);

        return $this->toast(redirect()->route('admin.products.index'), "Merged \"{$product->name}\" into \"{$keep->name}\".");
    }

    /** Merge dialog preview: resolves a slug to the product that would be kept. */
    public function lookup(Request $request): JsonResponse
    {
        $this->authorize('merge', new Product);
        $slug = mb_substr((string) $request->query('slug', ''), 0, 200);
        $p = $slug === '' ? null : Product::query()->where('slug', $slug)->first(['id', 'name', 'slug', 'status']);

        return response()->json(['product' => $p ? ['id' => $p->id, 'name' => $p->name, 'slug' => $p->slug, 'status' => $p->status->value] : null]);
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'options' => [
                'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
                'tags' => Tag::query()->orderBy('name')->limit(2000)->get(['id', 'name']),
                'pricing' => array_column(PricingModel::cases(), 'value'),
                'types' => array_column(ProductType::cases(), 'value'),
            ],
        ];
    }
}
