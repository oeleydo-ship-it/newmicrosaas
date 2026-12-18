<?php

namespace App\Http\Controllers\Owner;

use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Monitoring\Jobs\CheckUptime;
use App\Domain\Monitoring\Models\UptimeCheck;
use App\Domain\Monitoring\Models\UptimeMonitor;
use App\Domain\Owner\Models\ProductOwner;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner growth tools: uptime monitoring (plan-gated) and the embeddable social-proof widget.
 * Every query is scoped to products the signed-in user owns (primary owner or team member).
 */
class GrowthToolsController extends Controller
{
    public function __construct(private readonly PlanFeatures $features) {}

    public function uptime(Request $request): Response
    {
        $user = $request->user();
        $products = $this->ownedProducts($user);

        $monitors = UptimeMonitor::query()->whereIn('product_id', $products->pluck('id'))->get()->keyBy('product_id');

        return Inertia::render('Owner/Uptime', [
            'products' => $products->map(function (Product $p) use ($monitors) {
                $plan = $this->features->forProduct($p);
                /** @var UptimeMonitor|null $m */
                $m = $monitors->get($p->id);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'website_url' => $p->website_url,
                    'published' => $this->isPublished($p),
                    'entitled' => (bool) $plan['uptime_monitoring'],
                    'interval_minutes' => $plan['uptime_interval_minutes'],
                    'monitor' => $m ? [
                        'enabled' => $m->enabled,
                        'url' => $m->url,
                        'status' => $m->status,
                        'last_status_code' => $m->last_status_code,
                        'last_response_ms' => $m->last_response_ms,
                        'last_error' => $m->last_error,
                        'last_checked_at' => $m->last_checked_at?->toIso8601String(),
                        'status_changed_at' => $m->status_changed_at?->toIso8601String(),
                        'uptime_24h' => $m->uptimeSince(now()->subDay()),
                        'uptime_7d' => $m->uptimeSince(now()->subDays(7)),
                        'uptime_30d' => $m->uptimeSince(now()->subDays(30)),
                        'recent' => $m->checks()->orderByDesc('checked_at')->limit(60)->get()
                            ->reverse()->values()
                            ->map(fn (UptimeCheck $c) => [
                                'is_up' => $c->is_up,
                                'status_code' => $c->status_code,
                                'response_ms' => $c->response_ms,
                                'checked_at' => $c->checked_at->toIso8601String(),
                            ])->all(),
                    ] : null,
                ];
            })->values()->all(),
            'billing_url' => '/dashboard/billing',
        ]);
    }

    public function enableUptime(Request $request, Product $product): RedirectResponse
    {
        $user = $request->user();
        $this->assertOwns($user, $product);

        if (! $this->isPublished($product)) {
            return back()->withErrors(['uptime' => 'Uptime monitoring is available once the listing is published.']);
        }

        $plan = $this->features->forProduct($product);
        if (! $plan['uptime_monitoring']) {
            return back()->withErrors(['uptime' => 'Uptime monitoring is part of the Starter plan and up. Upgrade to switch it on.']);
        }

        $max = (int) $this->features->for($user)['uptime_monitors_max'];
        $inUse = UptimeMonitor::query()->whereIn('product_id', $this->ownedProducts($user)->pluck('id'))
            ->where('product_id', '!=', $product->id)->where('enabled', true)->count();
        if ($max > 0 && $inUse >= $max) {
            return back()->withErrors(['uptime' => "Your plan monitors up to {$max} website(s). Pause another monitor or upgrade."]);
        }

        $monitor = UptimeMonitor::query()->updateOrCreate(
            ['product_id' => $product->id],
            [
                'user_id' => $user->id,
                // Always the listing's own website: owners cannot point the checker at arbitrary URLs.
                'url' => (string) $product->website_url,
                'enabled' => true,
                'interval_minutes' => (int) ($plan['uptime_interval_minutes'] ?? 5),
                'next_check_at' => now()->addMinutes((int) ($plan['uptime_interval_minutes'] ?? 5)),
            ],
        );

        CheckUptime::dispatch($monitor->id); // first result right away

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Uptime monitoring is on. The first check is running.', 'variant' => 'success']);
    }

    public function disableUptime(Request $request, Product $product): RedirectResponse
    {
        $this->assertOwns($request->user(), $product);

        UptimeMonitor::query()->where('product_id', $product->id)->update(['enabled' => false, 'updated_at' => now()]);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Uptime monitoring paused.', 'variant' => 'success']);
    }

    public function widgets(Request $request): Response
    {
        $products = $this->ownedProducts($request->user())->filter(fn (Product $p) => $this->isPublished($p));

        return Inertia::render('Owner/Widgets', [
            'products' => $products->map(function (Product $p) {
                $plan = $this->features->forProduct($p);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'widget_types' => $plan['widget_types'],
                    'unbranded' => (bool) $plan['widget_unbranded'],
                    'script_url' => url("/widgets/{$p->slug}.js"),
                ];
            })->values()->all(),
            'all_types' => ['badge', 'card', 'reviews'],
            'billing_url' => '/dashboard/billing',
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, Product> */
    private function ownedProducts(User $user)
    {
        $team = ProductOwner::query()->where('user_id', $user->id)->pluck('product_id');

        return Product::query()
            ->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereIn('id', $team))
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'website_url', 'status', 'owner_id']);
    }

    private function assertOwns(User $user, Product $product): void
    {
        $owns = $product->owner_id === $user->id
            || ProductOwner::query()->where('user_id', $user->id)->where('product_id', $product->id)->exists();

        abort_unless($owns, 403);
    }

    private function isPublished(Product $product): bool
    {
        $status = $product->status instanceof \BackedEnum ? $product->status->value : $product->status;

        return $status === ProductStatus::Published->value;
    }
}
