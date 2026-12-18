<?php

namespace App\Http\Controllers\Dashboard;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\BillingUnavailable;
use App\Domain\Billing\Services\Monetization;
use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Billing\Services\StripeClient;
use App\Domain\Billing\Services\StripeWebhookProcessor;
use App\Domain\Billing\Services\SubscriptionBilling;
use App\Domain\Monitoring\Models\UptimeMonitor;
use App\Domain\SocialProof\Features;
use App\Domain\SocialProof\Models\SocialProofWidget;
use App\Domain\Tools\Models\SeoAudit;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Owner\Concerns\OwnsProducts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Dashboard -> Billing & plans: the owner's plan, usage, the pricing table, Stripe checkout and plan management. */
class BillingController extends Controller
{
    use OwnsProducts;

    public function __construct(private readonly PlanFeatures $features, private readonly SubscriptionBilling $billing) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $mine = $this->features->for($user);
        $productIds = $this->ownedProducts($user)->pluck('id');
        $current = $this->billing->current($user);

        $free = \App\Domain\Billing\Services\PlanCatalog::free();
        $plans = [['key' => 'free', 'name' => (string) $free['name'], 'tagline' => (string) ($free['tagline'] ?? ''), 'amount_formatted' => Monetization::formatMinor(0, (string) $free['currency']), 'interval' => 'month', 'popular' => false]];
        foreach (SubscriptionBilling::plans() as $key => $p) {
            $plans[] = [
                'key' => $key,
                'name' => (string) $p['name'],
                'tagline' => (string) ($p['tagline'] ?? ''),
                'amount_formatted' => Monetization::formatMinor((int) $p['amount_minor'], (string) $p['currency']),
                'interval' => (string) ($p['interval'] ?? 'month'),
                'popular' => (bool) ($p['popular'] ?? false),
            ];
        }
        $plans = array_map(fn ($p) => $p + ['features' => $this->features->describe($p['key'])], $plans);

        return Inertia::render('Dashboard/Billing', [
            'plans' => $plans,
            'feature_catalog' => Features::ALL,
            'current' => [
                'plan' => $mine['plan'],
                'features' => $mine,
                'subscription' => $current ? [
                    'id' => $current->id,
                    'plan' => $current->plan,
                    'plan_name' => StripeWebhookProcessor::planName($current->plan),
                    'status' => $current->status,
                    'amount_formatted' => Monetization::formatMinor((int) $current->amount_minor, (string) $current->currency),
                    'current_period_end' => $current->current_period_end?->toIso8601String(),
                    'cancel_at_period_end' => (bool) $current->cancel_at_period_end,
                ] : null,
            ],
            'usage' => [
                'products' => $productIds->count(),
                'uptime_monitors' => UptimeMonitor::query()->whereIn('product_id', $productIds)->where('enabled', true)->count(),
                'seo_audits_today' => SeoAudit::query()->where('user_id', $user->id)->where('trigger', 'manual')->where('created_at', '>=', now()->startOfDay())->count(),
                'social_proof_widgets' => SocialProofWidget::query()->whereIn('product_id', $productIds)->where('enabled', true)->count(),
            ],
            'payments' => Payment::query()->where('user_id', $user->id)->latest('id')->limit(12)->get()->map(fn (Payment $p) => [
                'id' => $p->id,
                'description' => $p->description ?? 'Payment',
                'status' => $p->status,
                'amount_formatted' => Monetization::formatMinor((int) $p->amount_minor, (string) $p->currency),
                'paid_at' => $p->paid_at?->toIso8601String(),
            ])->values()->all(),
            'can_purchase' => Monetization::isEnabled() && app(StripeClient::class)->configured(),
            'monetization_enabled' => Monetization::isEnabled(),
            'has_billing_account' => Subscription::query()->where('user_id', $user->id)->whereNotNull('stripe_customer_id')->exists(),
            'checkout' => in_array($request->query('checkout'), ['success', 'canceled'], true) ? $request->query('checkout') : null,
        ]);
    }

    public function checkout(Request $request): HttpResponse
    {
        $data = $request->validate(['plan' => ['required', 'string', Rule::in(array_keys(SubscriptionBilling::plans()))]]);

        try {
            return Inertia::location($this->billing->checkoutUrl($request->user(), $data['plan']));
        } catch (BillingUnavailable $e) {
            return back()->withErrors(['billing' => $e->getMessage()]);
        }
    }

    public function cancel(Request $request, Subscription $subscription): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);

        return $this->attempt(fn () => $this->billing->cancel($subscription), 'Your plan will end at the close of the current billing period.');
    }

    public function resume(Request $request, Subscription $subscription): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);

        return $this->attempt(fn () => $this->billing->resume($subscription), 'Your plan will keep renewing.');
    }

    public function portal(Request $request): HttpResponse
    {
        try {
            return Inertia::location($this->billing->portalUrl($request->user()));
        } catch (BillingUnavailable $e) {
            return back()->withErrors(['billing' => $e->getMessage()]);
        }
    }

    private function attempt(callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (BillingUnavailable $e) {
            return back()->withErrors(['billing' => $e->getMessage()]);
        }

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => $success, 'variant' => 'success']);
    }
}
