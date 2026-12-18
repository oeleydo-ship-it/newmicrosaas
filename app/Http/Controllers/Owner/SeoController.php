<?php

namespace App\Http\Controllers\Owner;

use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Catalog\Models\Product;
use App\Domain\Tools\Jobs\RunSeoAudit;
use App\Domain\Tools\Models\SeoAudit;
use App\Domain\Tools\Models\SeoMonitor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Owner\Concerns\OwnsProducts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Owner -> SEO audits: audit a listing's website on demand, keep the history, re-audit on the plan's schedule. */
class SeoController extends Controller
{
    use OwnsProducts;

    public function __construct(private readonly PlanFeatures $features) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $products = $this->ownedProducts($user, publishedOnly: true);
        $ids = $products->pluck('id');
        $monitors = SeoMonitor::query()->whereIn('product_id', $ids)->get()->keyBy('product_id');
        $mine = $this->features->for($user);

        return Inertia::render('Owner/Seo', [
            'products' => $products->map(function (Product $p) use ($monitors) {
                $plan = $this->features->forProduct($p);
                $history = SeoAudit::query()->where('product_id', $p->id)->latest('id')->limit(20)->get();
                $latest = $history->first();
                /** @var SeoMonitor|null $m */
                $m = $monitors->get($p->id);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'website_url' => $p->website_url,
                    'interval_days' => $plan['seo_audit_interval_days'],
                    'monitor' => $m ? ['enabled' => $m->enabled, 'next_audit_at' => $m->next_audit_at?->toIso8601String()] : null,
                    'latest' => $latest ? [
                        'id' => $latest->id,
                        'score' => $latest->score,
                        'error' => $latest->error,
                        'summary' => $latest->summary,
                        'checks' => $latest->checks,
                        'trigger' => $latest->trigger,
                        'created_at' => $latest->created_at->toIso8601String(),
                    ] : null,
                    'history' => $history->reverse()->values()->map(fn (SeoAudit $a) => [
                        'score' => $a->score,
                        'created_at' => $a->created_at->toIso8601String(),
                    ])->all(),
                ];
            })->values()->all(),
            'limits' => [
                'per_day' => (int) $mine['seo_manual_audits_per_day'],
                'used_today' => $this->usedToday($user->id),
                'plan' => $mine['plan'],
            ],
            'billing_url' => '/dashboard/billing',
        ]);
    }

    public function audit(Request $request, Product $product): RedirectResponse
    {
        $user = $request->user();
        $this->assertOwns($user, $product);
        if (! $this->isPublished($product) || ! $product->website_url) {
            return back()->withErrors(['seo' => 'SEO audits are available once the listing is published with a website.']);
        }

        $plan = $this->features->for($user);
        if (! $plan['seo_audits']) {
            return back()->withErrors(['seo' => 'SEO audits are not included in your plan.']);
        }
        if ($this->usedToday($user->id) >= (int) $plan['seo_manual_audits_per_day']) {
            return back()->withErrors(['seo' => "You've used today's {$plan['seo_manual_audits_per_day']} manual audit(s). Upgrade for more, or try again tomorrow."]);
        }

        RunSeoAudit::dispatch($product->id, $user->id, 'manual');

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Audit started. Results appear here in a few seconds.', 'variant' => 'success']);
    }

    public function enableMonitor(Request $request, Product $product): RedirectResponse
    {
        $this->assertOwns($request->user(), $product);
        $days = $this->features->forProduct($product)['seo_audit_interval_days'];
        if ($days === null) {
            return back()->withErrors(['seo' => 'Scheduled audits are part of the Starter plan and up.']);
        }

        SeoMonitor::query()->updateOrCreate(['product_id' => $product->id], [
            'user_id' => $request->user()->id,
            'enabled' => true,
            'next_audit_at' => now()->addDays($days),
        ]);

        $cadence = $days === 1 ? 'every day' : "every {$days} days";

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => "Scheduled audits on: {$cadence}. We'll alert you if the score drops.", 'variant' => 'success']);
    }

    public function disableMonitor(Request $request, Product $product): RedirectResponse
    {
        $this->assertOwns($request->user(), $product);
        SeoMonitor::query()->where('product_id', $product->id)->update(['enabled' => false, 'updated_at' => now()]);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Scheduled audits paused.', 'variant' => 'success']);
    }

    private function usedToday(int $userId): int
    {
        return SeoAudit::query()->where('user_id', $userId)->where('trigger', 'manual')->where('created_at', '>=', now()->startOfDay())->count();
    }
}
