<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\Monetization;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Product owner billing & sponsored placement checkout (gated by `monetization` middleware). */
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

        $plans = collect((array) config('monetization.plans', []))->map(fn (array $plan, string $key) => [
            'key' => $key,
            'name' => $plan['name'],
            'slot' => $plan['slot'],
            'amount_minor' => (int) $plan['amount_minor'],
            'currency' => (string) $plan['currency'],
            'amount_formatted' => Monetization::formatMinor((int) $plan['amount_minor'], (string) $plan['currency']),
            'duration_days' => $plan['duration_days'] ?? null,
            'interval' => $plan['interval'] ?? null,
        ])->values()->all();

        return Inertia::render('Owner/Billing', [
            'plans' => $plans,
            'products' => $products,
            'placements' => $placements,
            'subscriptions' => $subscriptions,
            'payments' => $payments,
        ]);
    }

    public function checkout(Request $request): RedirectResponse
    {
        $planKeys = array_keys((array) config('monetization.plans', []));

        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'plan' => ['required', 'string', Rule::in($planKeys)],
        ]);

        $product = Product::query()
            ->where('id', (int) $validated['product_id'])
            ->where('owner_id', $request->user()->id)
            ->where('status', ProductStatus::Published->value)
            ->firstOrFail();

        $plan = (array) config('monetization.plans.'.$validated['plan']);

        SponsoredPlacement::query()->create([
            'product_id' => $product->id,
            'user_id' => $request->user()->id,
            'slot' => (string) $plan['slot'],
            'status' => 'pending',
            'amount_minor' => (int) $plan['amount_minor'],
            'currency' => (string) $plan['currency'],
        ]);

        return redirect()
            ->route('owner.billing')
            ->with('toast', ['id' => uniqid('t', true), 'message' => 'Sponsored placement checkout initiated (awaiting Stripe confirmation).', 'variant' => 'success']);
    }
}
