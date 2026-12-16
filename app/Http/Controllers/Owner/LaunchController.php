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
        $user = $request->user();

        $launches = Launch::query()
            ->whereHas('product', fn ($q) => $q->where('owner_id', $user->id))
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
            ->where('owner_id', $user->id)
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
        $products = Product::query()
            ->where('owner_id', $request->user()->id)
            ->where('status', ProductStatus::Published->value)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'tagline'])
            ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'slug' => $p->slug, 'tagline' => $p->tagline])
            ->values()
            ->all();

        return Inertia::render('Owner/Launches/Create', [
            'products' => $products,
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
