<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * One-off Stripe Checkout (mode=payment) for a sponsored placement plan. Creates a pending placement first; the
 * checkout.session.completed webhook (StripeWebhookProcessor) activates it via the placement_id metadata.
 * Nothing here makes a product sponsored: an unpaid checkout leaves the placement pending.
 */
class SponsoredCheckout
{
    public function __construct(private readonly StripeClient $stripe) {}

    public function checkoutUrl(User $user, Product $product, string $planKey): string
    {
        if (! Monetization::isEnabled()) {
            throw new BillingUnavailable('Sponsored placements are not on sale yet.');
        }
        if (! $this->stripe->configured()) {
            throw new BillingUnavailable('Payments are not set up yet. Please try again later.');
        }

        $plan = PlanCatalog::sponsoredPlans()[$planKey] ?? throw new BillingUnavailable('That placement is not available.');
        $days = max(1, (int) ($plan['duration_days'] ?? 7));
        $slot = (string) ($plan['slot'] ?? 'directory');

        $placement = SponsoredPlacement::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'slot' => $slot,
            'status' => 'pending',
            'amount_minor' => (int) $plan['amount_minor'],
            'currency' => (string) $plan['currency'],
        ]);

        $metadata = [
            'kind' => 'sponsored_placement',
            'user_id' => (string) $user->id,
            'product_id' => (string) $product->id,
            'plan' => $planKey,
            'slot' => $slot,
            'duration_days' => (string) $days,
            'placement_id' => (string) $placement->id,
        ];

        try {
            $session = $this->stripe->post('checkout/sessions', [
                'mode' => 'payment',
                'client_reference_id' => (string) $user->id,
                'customer_email' => $user->email,
                'success_url' => url('/owner/billing').'?checkout=success',
                'cancel_url' => url('/owner/billing').'?checkout=canceled',
                'allow_promotion_codes' => 'true',
                'metadata' => $metadata,
                'payment_intent_data' => ['metadata' => $metadata],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => (string) $plan['currency'],
                        'unit_amount' => (int) $plan['amount_minor'],
                        'product_data' => [
                            'name' => Str::limit($plan['name'].' — '.$product->name, 240),
                            'description' => "{$days} days of sponsored placement on ".config('app.name').'.',
                        ],
                    ],
                ]],
            ], 'sponsored:'.$placement->id);
        } catch (\Throwable $e) {
            $placement->forceFill(['status' => 'canceled'])->save();

            throw $e instanceof BillingUnavailable ? $e : new BillingUnavailable('Could not start checkout. Please try again.');
        }

        $url = (string) ($session['url'] ?? '');
        if (! str_starts_with($url, 'https://')) {
            $placement->forceFill(['status' => 'canceled'])->save();

            throw new BillingUnavailable('Our payment provider did not return a checkout page. Please try again.');
        }

        return $url;
    }
}
