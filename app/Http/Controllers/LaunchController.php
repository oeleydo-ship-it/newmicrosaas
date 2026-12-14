<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Services\LaunchSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Public launch hub (/launches) and launch detail page (/launches/{slug}). */
class LaunchController extends Controller
{
    public function index(Request $request): Response
    {
        $view = in_array($request->query('view'), ['live', 'upcoming', 'past'], true)
            ? (string) $request->query('view')
            : 'live';

        $base = Launch::query()
            ->whereHas('product', fn ($q) => $q->where('status', ProductStatus::Published->value))
            ->with(['product:id,name,slug,tagline,logo_path,pricing_model', 'product.categories:id,name,slug']);

        $query = match ($view) {
            'upcoming' => (clone $base)->where('status', LaunchStatus::Scheduled->value)->orderBy('launch_date')->orderBy('id'),
            'past' => (clone $base)->where('status', LaunchStatus::Ended->value)->orderByDesc('launch_date')->orderByDesc('votes_count')->orderBy('id'),
            default => (clone $base)->where('status', LaunchStatus::Live->value)->orderByDesc('votes_count')->orderBy('id'),
        };

        $launches = $query->paginate((int) config('launch.per_page', 20))->withQueryString()
            ->through(fn (Launch $l) => [
                'id' => $l->id,
                'slug' => $l->slug,
                'status' => $l->status->value,
                'tagline' => $l->tagline,
                'launch_date' => $l->launch_date->toDateString(),
                'votes_count' => $l->votes_count,
                'comments_count' => $l->comments_count,
                'product' => [
                    'id' => $l->product->id,
                    'name' => $l->product->name,
                    'slug' => $l->product->slug,
                    'logo_url' => ProductCardPresenter::logoUrl($l->product->logo_path),
                    'pricing_model' => $l->product->pricing_model?->value ?? $l->product->pricing_model,
                    'categories' => $l->product->categories->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->values()->all(),
                ],
            ]);

        return Inertia::render('Launches/Index', [
            'view' => $view,
            'timezone' => LaunchSettings::timezone(),
            'today' => LaunchSettings::today()->toDateString(),
            'counts' => [
                'live' => (clone $base)->where('status', LaunchStatus::Live->value)->count(),
                'upcoming' => (clone $base)->where('status', LaunchStatus::Scheduled->value)->count(),
                'past' => (clone $base)->where('status', LaunchStatus::Ended->value)->count(),
            ],
            'launches' => $launches,
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $launch = Launch::query()
            ->where('slug', $slug)
            ->with(['product.categories:id,name,slug', 'product.owner.profile'])
            ->firstOrFail();

        Gate::authorize('view', $launch);

        $product = $launch->product;

        return Inertia::render('Launches/Show', [
            'launch' => [
                'id' => $launch->id,
                'slug' => $launch->slug,
                'status' => $launch->status->value,
                'tagline' => $launch->tagline,
                'description' => $launch->description,
                'launch_date' => $launch->launch_date->toDateString(),
                'scheduled_at' => $launch->scheduled_at?->toIso8601String(),
                'activated_at' => $launch->activated_at?->toIso8601String(),
                'ends_at' => $launch->ends_at?->toIso8601String(),
                'votes_count' => $launch->votes_count,
                'comments_count' => $launch->comments_count,
                'can_edit' => $request->user() ? $request->user()->can('update', $launch) : false,
            ],
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'tagline' => $product->tagline,
                'website_url' => ProductCardPresenter::safeUrl($product->website_url),
                'logo_url' => ProductCardPresenter::logoUrl($product->logo_path),
                'votes_count' => $product->votes_count,
                'categories' => $product->categories->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->values()->all(),
            ],
            'timezone' => LaunchSettings::timezone(),
        ]);
    }
}
