<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\BillingUnavailable;
use App\Domain\Billing\Services\Monetization;
use App\Domain\Billing\Services\PlanCatalog;
use App\Domain\Billing\Services\SponsoredCheckout;
use App\Domain\Billing\Services\StripeClient;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Owner → Sponsored placements: buy a sponsored slot for a product (Stripe Checkout via SponsoredCheckout). */
class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $products = Product::query()
            ->where('owner_id', $user->id)
            ->where('status', ProductStatus::Published->value)
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map->only(['id', 'name', 'slug'])
            ->values()
            ->all();

        $placements = SponsoredPlacement::query()
            ->where('user_id', $user->id)
            ->with('product:id,name,slug')
            ->latest('id')
            ->get()
            ->map(fn (SponsoredPlacement $p) => [
                'id' => $p->id,
                'slot' => $p->slot,
                'status' => $p->status,
                'amount_formatted' => Monetization::formatMinor($p->amount_minor, $p->currency),
                'starts_at' => $p->starts_at?->toIso8601String(),
                'ends_at' => $p->ends_at?->toIso8601String(),
                'product' => $p->product ? ['name' => $p->product->name, 'slug' => $p->product->slug] : null,
            ])
            ->values()
            ->all();

        $subscriptions = Subscription::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->get()
            ->map(fn (Subscription $s) => [
                'id' => $s->id,
                'plan' => $s->plan,
                'status' => $s->status,
                'amount_formatted' => Monetization::formatMinor($s->amount_minor, $s->currency),
                'current_period_end' => $s->current_period_end?->toIso8601String(),
                'canceled_at' => $s->canceled_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $payments = Payment::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (Payment $p) => [
                'id' => $p->id,
                'description' => $p->description ?? 'Payment',
                'status' => $p->status,
                'amount_formatted' => Monetization::formatMinor($p->amount_minor, $p->currency),
                'paid_at' => $p->paid_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $plans = collect(PlanCatalog::sponsoredPlans())->map(fn (array $plan, string $key) => [
            'key' => $key,
            'name' => $plan['name'],
            'tagline' => $plan['tagline'],
            'slot' => $plan['slot'],
            'amount_minor' => (int) $plan['amount_minor'],
            'currency' => (string) $plan['currency'],
            'amount_formatted' => Monetization::formatMinor((int) $plan['amount_minor'], (string) $plan['currency']),
            'duration_days' => $plan['duration_days'],
        ])->values()->all();

        return Inertia::render('Owner/Billing', [
            'plans' => $plans,
            'products' => $products,
            'placements' => $placements,
            'subscriptions' => $subscriptions,
            'payments' => $payments,
            'can_purchase' => Monetization::isEnabled() && app(StripeClient::class)->configured(),
            'monetization_enabled' => Monetization::isEnabled(),
            'checkout' => in_array($request->query('checkout'), ['success', 'canceled'], true) ? $request->query('checkout') : null,
            'selected_product' => $request->integer('product') ?: null,
        ]);
    }

    public function checkout(Request $request, SponsoredCheckout $checkout): HttpResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer'],
            'plan' => ['required', 'string', Rule::in(array_keys(PlanCatalog::sponsoredPlans()))],
        ]);

        $product = Product::query()
            ->where('id', (int) $validated['product_id'])
            ->where('owner_id', $request->user()->id)
            ->where('status', ProductStatus::Published->value)
            ->first();
        if ($product === null) {
            return back()->withErrors(['product_id' => 'Choose one of your published products.']);
        }

        try {
            return Inertia::location($checkout->checkoutUrl($request->user(), $product, $validated['plan']));
        } catch (BillingUnavailable $e) {
            return back()->withErrors(['billing' => $e->getMessage()]);
        }
    }
}
