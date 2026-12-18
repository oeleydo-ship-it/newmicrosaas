<?php

namespace App\Http\Controllers\Owner;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Launch\Actions\ScheduleLaunch;
use App\Domain\Launch\Actions\UpdateLaunch;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Services\LaunchSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Verified product owners schedule, edit, and cancel launches for their published products. */
class LaunchController extends Controller
{
    public function index(Request $request): Response
    {
        app(\App\Domain\Launch\Actions\ActivateScheduledLaunches::class)->syncDue();

        $user = $request->user();
        $isAdmin = $user->hasAnyRole(['admin', 'super_admin']);

        $launches = Launch::query()
            ->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhereHas('product', fn ($p) => $p->where('owner_id', $user->id)->orWhere('submitted_by', $user->id));
            })
            ->with('product:id,name,slug,logo_path,status')
            ->orderByDesc('launch_date')
            ->orderByDesc('id')
            ->paginate((int) config('launch.per_page', 20))
            ->through(fn (Launch $l) => [
                'id' => $l->id,
                'slug' => $l->slug,
                'status' => $l->status->value,
                'tagline' => $l->tagline,
                'launch_date' => $l->launch_date->toDateString(),
                'votes_count' => $l->votes_count,
                'can_edit' => $user->can('update', $l),
                'product' => [
                    'id' => $l->product->id,
                    'name' => $l->product->name,
                    'slug' => $l->product->slug,
                    'logo_url' => ProductCardPresenter::logoUrl($l->product->logo_path),
                ],
            ]);

        $ownedPublishedCount = Product::query()
            ->when(! $isAdmin, fn ($q) => $q->where(fn ($sub) => $sub->where('owner_id', $user->id)->orWhere('submitted_by', $user->id)))
            ->where('status', ProductStatus::Published->value)
            ->count();

        return Inertia::render('Owner/Launches/Index', [
            'launches' => $launches,
            'owned_published_count' => $ownedPublishedCount,
            'timezone' => LaunchSettings::timezone(),
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user->hasAnyRole(['admin', 'super_admin']);

        $products = Product::query()
            ->when(! $isAdmin, fn ($q) => $q->where(fn ($sub) => $sub->where('owner_id', $user->id)->orWhere('submitted_by', $user->id)))
            ->where('status', ProductStatus::Published->value)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'tagline'])
            ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'slug' => $p->slug, 'tagline' => $p->tagline])
            ->values()
            ->all();

        return Inertia::render('Owner/Launches/Create', [
            'products' => $products,
            'categories' => \App\Domain\Catalog\Models\Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'pricing_models' => array_column(\App\Domain\Catalog\Enums\PricingModel::cases(), 'value'),
            'today' => LaunchSettings::today()->toDateString(),
            'timezone' => LaunchSettings::timezone(),
            'require_approval' => LaunchSettings::requireApproval(),
            'limits' => [
                'tagline_max' => (int) config('launch.tagline_max', 160),
                'description_max' => (int) config('launch.description_max', 5000),
            ],
        ]);
    }

    public function store(Request $request, ScheduleLaunch $schedule): RedirectResponse
    {
        $mode = $request->input('mode', 'existing') === 'new' ? 'new' : 'existing';

        if ($mode === 'new') {
            $validated = $request->validate([
                'product_name' => ['required', 'string', 'min:2', 'max:120'],
                'website_url' => ['required', 'url', 'max:500'],
                'launch_date' => ['required', 'string'],
                'launch_time' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}$/'],
                'tagline' => ['required', 'string', 'max:'.config('launch.tagline_max', 160)],
                'description' => ['nullable', 'string', 'max:'.config('launch.description_max', 5000)],
                'pricing_model' => ['nullable', 'string', 'in:'.implode(',', array_column(\App\Domain\Catalog\Enums\PricingModel::cases(), 'value'))],
                'starting_price' => ['nullable', 'string', 'max:40'],
                'affiliate_commission' => ['nullable', 'string', 'max:60'],
                'promo_code' => ['nullable', 'string', 'max:60'],
                'promo_description' => ['nullable', 'string', 'max:240'],
                'categories' => ['sometimes', 'array', 'max:4'],
                'categories.*' => ['integer', 'exists:categories,id'],
                'founders' => ['nullable', 'string', 'max:400'],
                'tech_stack' => ['sometimes', 'array', 'max:20'],
                'tech_stack.*' => ['string', 'max:50'],
                'indie_tags' => ['sometimes', 'array', 'max:10'],
                'indie_tags.*' => ['string', 'max:40'],
                'is_unique' => ['sometimes', 'boolean'],
                // At least one alternative unless declared unique (drafts may be saved incomplete).
                'alternatives_to' => [\Illuminate\Validation\Rule::requiredIf(fn () => ! $request->boolean('is_unique') && ! $request->boolean('save_as_draft')), 'array', 'max:3'],
                'alternatives_to.*' => ['string', 'max:60'],
                'status_badges' => ['sometimes', 'array', 'max:4'],
                'status_badges.*' => ['string', 'in:'.implode(',', \App\Domain\Catalog\Support\FounderBadges::keys())],
                'logo_file' => ['nullable', 'file', 'max:'.config('submission.logo_max_kb', 10240)],
                'screenshot_file' => ['nullable', 'file', 'max:'.config('submission.screenshot_max_kb', 20480)],
                'save_as_draft' => ['sometimes', 'boolean'],
            ]);

            $user = $request->user();
            $slugBase = \Illuminate\Support\Str::slug($validated['product_name']) ?: 'product-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
            $slug = $slugBase;
            $i = 2;
            while (Product::withTrashed()->where('slug', $slug)->exists()) {
                $slug = $slugBase.'-'.$i++;
            }

            $cleanList = static fn (array $items, int $max, int $maxLen): array => array_slice(
                array_values(array_unique(array_filter(array_map(
                    static fn ($v) => \Illuminate\Support\Str::limit(trim(strip_tags((string) $v)), $maxLen, ''),
                    $items
                )))),
                0,
                $max
            );

            $founders = $cleanList(explode(',', (string) ($validated['founders'] ?? '')), 10, 80);

            $product = Product::query()->create([
                'name' => trim($validated['product_name']),
                'slug' => $slug,
                'website_url' => trim($validated['website_url']),
                'tagline' => trim($validated['tagline']),
                'description' => trim((string) ($validated['description'] ?? '')) ?: trim($validated['tagline']),
                'pricing_model' => $validated['pricing_model'] ?? 'unknown',
                'starting_price' => trim((string) ($validated['starting_price'] ?? '')) ?: null,
                'affiliate_commission' => trim((string) ($validated['affiliate_commission'] ?? '')) ?: null,
                'promo_code' => trim((string) ($validated['promo_code'] ?? '')) ?: null,
                'promo_description' => trim((string) ($validated['promo_description'] ?? '')) ?: null,
                'founders' => $founders,
                'tech_stack' => $cleanList((array) ($validated['tech_stack'] ?? []), 20, 50),
                'indie_tags' => $cleanList((array) ($validated['indie_tags'] ?? []), 10, 40),
                'alternatives_to' => $request->boolean('is_unique') ? [] : $cleanList((array) ($validated['alternatives_to'] ?? []), 3, 60),
                'is_unique' => $request->boolean('is_unique'),
                'status_badges' => \App\Domain\Catalog\Support\FounderBadges::normalize((array) ($validated['status_badges'] ?? [])),
                'status' => ProductStatus::Published,
                'published_at' => now(),
                'last_verified_at' => now(),
                'last_activity_at' => now(),
                'iso_week' => now()->format('o-\WW'),
                'submitted_by' => $user->id,
                'owner_id' => $user->id,
            ]);

            if (! empty($validated['categories'])) {
                $product->syncCategories(array_map('intval', $validated['categories']));
            }

            if ($request->hasFile('logo_file')) {
                try {
                    app(\App\Domain\Catalog\Actions\UploadProductAsset::class)->handle($product, 'logo', $request->file('logo_file'));
                } catch (\Throwable) {
                    // non-fatal: launch still proceeds
                }
            }
            if ($request->hasFile('screenshot_file')) {
                try {
                    app(\App\Domain\Catalog\Actions\UploadProductAsset::class)->handle($product, 'screenshot', $request->file('screenshot_file'));
                } catch (\Throwable) {
                    // non-fatal: launch still proceeds
                }
            }

            app(\App\Domain\Forum\Actions\EnsureLaunchForumThread::class)->handle($product, $user);

            $launch = $schedule->handle($user, $product, $validated);

            return redirect()
                ->route('owner.launches.index')
                ->with('toast', ['id' => uniqid('t', true), 'message' => 'Standalone launch created ('.$launch->status->value.').', 'variant' => 'success']);
        }

        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'launch_date' => ['required', 'string'],
            'launch_time' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'tagline' => ['required', 'string', 'max:'.config('launch.tagline_max', 160)],
            'description' => ['nullable', 'string', 'max:'.config('launch.description_max', 5000)],
            'save_as_draft' => ['sometimes', 'boolean'],
        ]);

        $product = Product::query()->findOrFail($validated['product_id']);
        Gate::authorize('create', [Launch::class, $product]);

        $launch = $schedule->handle($request->user(), $product, $validated);

        return redirect()
            ->route('owner.launches.index')
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Launch saved ('.$launch->status->value.').', 'variant' => 'success']);
    }

    public function edit(Request $request, Launch $launch): Response
    {
        $launch->load('product:id,name,slug,owner_id');
        Gate::authorize('update', $launch);

        return Inertia::render('Owner/Launches/Edit', [
            'launch' => [
                'id' => $launch->id,
                'slug' => $launch->slug,
                'status' => $launch->status->value,
                'launch_date' => $launch->launch_date->toDateString(),
                'tagline' => $launch->tagline,
                'description' => $launch->description,
                'product' => ['id' => $launch->product->id, 'name' => $launch->product->name, 'slug' => $launch->product->slug],
            ],
            'today' => LaunchSettings::today()->toDateString(),
            'timezone' => LaunchSettings::timezone(),
            'require_approval' => LaunchSettings::requireApproval(),
            'limits' => [
                'tagline_max' => (int) config('launch.tagline_max', 160),
                'description_max' => (int) config('launch.description_max', 5000),
            ],
        ]);
    }

    public function update(Request $request, Launch $launch, UpdateLaunch $update): RedirectResponse
    {
        $launch->load('product');
        Gate::authorize('update', $launch);

        $validated = $request->validate([
            'launch_date' => ['required', 'string'],
            'tagline' => ['required', 'string', 'max:'.config('launch.tagline_max', 160)],
            'description' => ['nullable', 'string', 'max:'.config('launch.description_max', 5000)],
            'save_as_draft' => ['sometimes', 'boolean'],
        ]);

        $update->handle($launch, $validated);

        return redirect()
            ->route('owner.launches.index')
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Launch updated.', 'variant' => 'success']);
    }

    public function destroy(Launch $launch): RedirectResponse
    {
        $launch->load('product');
        Gate::authorize('delete', $launch);

        $launch->delete();

        return redirect()
            ->route('owner.launches.index')
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Launch cancelled.', 'variant' => 'success']);
    }
}
