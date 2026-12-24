<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Identity\Services\PublicIdentity;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Models\LaunchComment;
use App\Domain\Launch\Models\LaunchRanking;
use App\Domain\Launch\Services\LaunchSettings;
use App\Support\Seo\PageTitle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Public launch hub (/launches) and launch detail page (/launches/{slug}). */
class LaunchController extends Controller
{
    public function index(Request $request): Response
    {
        app(\App\Domain\Launch\Actions\ActivateScheduledLaunches::class)->syncDue();

        $view = in_array($request->query('view'), ['live', 'upcoming', 'past'], true)
            ? (string) $request->query('view')
            : 'live';

        $base = Launch::query()
            ->whereHas('product', fn ($q) => $q->where('status', ProductStatus::Published->value))
            ->with(['product:id,name,slug,tagline,logo_path,pricing_model', 'product.categories:id,name,slug', 'rankings']);

        $query = match ($view) {
            'upcoming' => (clone $base)->where('status', LaunchStatus::Scheduled->value)->orderBy('launch_date')->orderBy('id'),
            'past' => (clone $base)->where('status', LaunchStatus::Ended->value)->orderByDesc('launch_date')->orderByDesc('votes_count')->orderBy('id'),
            default => (clone $base)->where('status', LaunchStatus::Live->value)->orderByDesc('votes_count')->orderBy('id'),
        };

        $paginated = $query->paginate((int) config('launch.per_page', 20))->withQueryString();
        $launchIds = $paginated->getCollection()->pluck('id')->all();
        $viewer = $request->user();
        $votedIds = $viewer && $launchIds !== []
            ? DB::table('launch_votes')->where('user_id', $viewer->id)->whereIn('launch_id', $launchIds)->pluck('launch_id')->flip()->all()
            : [];

        $launches = $paginated->through(function (Launch $l) use ($votedIds) {
            $ranking = $l->rankings->sortBy('rank')->first();

            return [
                'id' => $l->id,
                'slug' => $l->slug,
                'status' => $l->status->value,
                'tagline' => $l->tagline,
                'launch_date' => $l->launch_date->toDateString(),
                'scheduled_at' => $l->scheduled_at?->toIso8601String(),
                'ends_at' => $l->ends_at?->toIso8601String(),
                'votes_count' => $l->votes_count,
                'viewer_voted' => isset($votedIds[$l->id]),
                'comments_count' => $l->comments_count,
                'ranking' => $ranking ? [
                    'rank' => $ranking->rank,
                    'votes' => $ranking->votes,
                    'badge' => $ranking->badge,
                    'badge_url' => $ranking->badge ? url("/badges/{$l->id}.svg") : null,
                ] : null,
                'product' => [
                    'id' => $l->product->id,
                    'name' => $l->product->name,
                    'slug' => $l->product->slug,
                    'logo_url' => ProductCardPresenter::logoUrl($l->product->logo_path),
                    'pricing_model' => $l->product->pricing_model?->value ?? $l->product->pricing_model,
                    'categories' => $l->product->categories->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->values()->all(),
                ],
            ];
        });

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
        app(\App\Domain\Launch\Actions\ActivateScheduledLaunches::class)->syncDue();

        $launch = Launch::query()
            ->where('slug', $slug)
            ->with(['product.categories:id,name,slug', 'product.owner.profile'])
            ->firstOrFail();

        Gate::authorize('view', $launch);

        $viewer = $request->user();
        $product = $launch->product;

        $viewerVoted = $viewer !== null && DB::table('launch_votes')
            ->where('user_id', $viewer->id)
            ->where('launch_id', $launch->id)
            ->exists();

        $ranking = LaunchRanking::query()
            ->where('launch_id', $launch->id)
            ->orderBy('rank')
            ->first();

        $allComments = LaunchComment::query()
            ->where('launch_id', $launch->id)
            ->whereNull('hidden_at')
            ->with('user.profile')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $commentIds = $allComments->pluck('id')->all();
        $likedIds = $viewer && $commentIds !== []
            ? DB::table('launch_comment_likes')->where('user_id', $viewer->id)->whereIn('comment_id', $commentIds)->pluck('comment_id')->flip()->all()
            : [];
        $reportedIds = $viewer && $commentIds !== []
            ? DB::table('launch_comment_reports')->where('user_id', $viewer->id)->whereIn('comment_id', $commentIds)->pluck('comment_id')->flip()->all()
            : [];

        $isMod = $viewer !== null && $viewer->hasAnyRole(['moderator', 'admin', 'super_admin']);

        $format = function (LaunchComment $c) use ($viewer, $likedIds, $reportedIds, $isMod, $product): array {
            return [
                'id' => $c->id,
                'parent_id' => $c->parent_id,
                'body' => $c->body,
                'likes_count' => $c->likes_count,
                'viewer_liked' => isset($likedIds[$c->id]),
                'viewer_reported' => isset($reportedIds[$c->id]),
                'can_delete' => $viewer !== null && ($c->user_id === $viewer->id || $isMod),
                'can_report' => $viewer !== null && $c->user_id !== $viewer->id && ! isset($reportedIds[$c->id]),
                'is_maker' => $c->user_id !== null && $product->owner_id === $c->user_id,
                'author' => PublicIdentity::name($c->user),
                'author_username' => PublicIdentity::username($c->user),
                'created_at' => $c->created_at?->toIso8601String(),
            ];
        };

        $byParent = $allComments->groupBy('parent_id');
        $threads = ($byParent->get(null) ?? collect())->map(function (LaunchComment $root) use ($byParent, $format) {
            $data = $format($root);
            $data['replies'] = ($byParent->get($root->id) ?? collect())->map($format)->values()->all();

            return $data;
        })->values()->all();

        return Inertia::render('Launches/Show', [
            'seo' => [
                'title' => PageTitle::fit($product->name, 40)." Launch ({$launch->launch_date->toDateString()})",
                'description' => $launch->tagline ?: $product->tagline ?: "{$product->name} on launch day: votes, comments and details.",
                'canonical' => url("/launches/{$launch->slug}"),
            ],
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
                'viewer_voted' => $viewerVoted,
                'comments_count' => $launch->comments_count,
                'can_edit' => $viewer ? $viewer->can('update', $launch) : false,
                'ranking' => $ranking ? [
                    'rank' => $ranking->rank,
                    'votes' => $ranking->votes,
                    'badge' => $ranking->badge,
                    'badge_url' => $ranking->badge ? url("/badges/{$launch->id}.svg") : null,
                ] : null,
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
            'comments' => $threads,
            'timezone' => LaunchSettings::timezone(),
        ]);
    }
}
