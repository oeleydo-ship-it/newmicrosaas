<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Owner subscriptions to the subscription plans in PlanCatalog (Admin → Plans & pricing): Stripe Checkout for new plans,
 * cancel at period end / resume, and the Stripe customer portal for cards and invoices. The webhook
 * (StripeWebhookProcessor) is what actually activates or ends a subscription; nothing here grants features.
 */
class SubscriptionBilling
{
    public function __construct(private readonly StripeClient $stripe) {}

    /** @return array<string, array<string, mixed>> */
    public static function plans(): array
    {
        return PlanCatalog::subscriptionPlans();
    }

    /** The user's live paid subscription (active/trialing/past_due and not yet expired), newest first. */
    public function current(User $user): ?Subscription
    {
        return Subscription::query()
            ->where('user_id', $user->id)
            // Retired (inactive) plans still count: their subscribers keep the plan until it ends.
            ->whereIn('plan', array_keys(PlanCatalog::subscriptionPlans(activeOnly: false)))
            ->whereIn('status', ['active', 'trialing', 'past_due'])
            ->where(fn ($q) => $q->whereNull('current_period_end')->orWhere('current_period_end', '>', now()))
            ->latest('id')
            ->first();
    }

    /** Stripe Checkout URL for a new subscription to $planKey. */
    public function checkoutUrl(User $user, string $planKey): string
    {
        $this->assertAvailable();
        $plan = self::plans()[$planKey] ?? throw new BillingUnavailable('That plan does not exist.');

        if ($this->current($user) !== null) {
            throw new BillingUnavailable('You already have a plan. Change or cancel it from "Manage billing" first.');
        }

        $customer = Subscription::query()->where('user_id', $user->id)->whereNotNull('stripe_customer_id')->latest('id')->value('stripe_customer_id');
        $metadata = ['user_id' => (string) $user->id, 'plan' => $planKey, 'kind' => 'owner_subscription'];

        $params = [
            'mode' => 'subscription',
            'client_reference_id' => (string) $user->id,
            'success_url' => url('/dashboard/billing').'?checkout=success',
            'cancel_url' => url('/dashboard/billing').'?checkout=canceled',
            'allow_promotion_codes' => 'true',
            'metadata' => $metadata,
            'subscription_data' => ['metadata' => $metadata],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => (string) $plan['currency'],
                    'unit_amount' => (int) $plan['amount_minor'],
                    'recurring' => ['interval' => (string) ($plan['interval'] ?? 'month')],
                    'product_data' => ['name' => config('app.name').' '.$plan['name']],
                ],
            ]],
        ];
        $params += $customer ? ['customer' => $customer] : ['customer_email' => $user->email];

        $session = $this->stripe->post('checkout/sessions', $params, 'checkout:'.$user->id.':'.$planKey.':'.Str::uuid());
        $url = (string) ($session['url'] ?? '');
        if (! str_starts_with($url, 'https://')) {
            throw new BillingUnavailable('Our payment provider did not return a checkout page. Please try again.');
        }

        return $url;
    }

    public function cancel(Subscription $subscription): void
    {
        $this->setCancelAtPeriodEnd($subscription, true);
    }

    public function resume(Subscription $subscription): void
    {
        $this->setCancelAtPeriodEnd($subscription, false);
    }

    /** Stripe customer portal (payment method, invoices, plan changes if configured in Stripe). */
    public function portalUrl(User $user): string
    {
        $this->assertAvailable();
        $customer = Subscription::query()->where('user_id', $user->id)->whereNotNull('stripe_customer_id')->latest('id')->value('stripe_customer_id');
        if (! $customer) {
            throw new BillingUnavailable('There is no billing account yet. Choose a plan first.');
        }

        $session = $this->stripe->post('billing_portal/sessions', ['customer' => $customer, 'return_url' => url('/dashboard/billing')]);

        return (string) ($session['url'] ?? throw new BillingUnavailable('Could not open the billing portal.'));
    }

    private function setCancelAtPeriodEnd(Subscription $subscription, bool $cancel): void
    {
        $this->assertAvailable();
        if (! $subscription->stripe_subscription_id) {
            throw new BillingUnavailable('This subscription is not managed by Stripe.');
        }

        $this->stripe->post('subscriptions/'.rawurlencode($subscription->stripe_subscription_id), ['cancel_at_period_end' => $cancel ? 'true' : 'false']);

        // Mirror locally right away; the customer.subscription.updated webhook confirms it.
        $subscription->forceFill([
            'cancel_at_period_end' => $cancel,
            'canceled_at' => $cancel ? now() : null,
        ])->save();
    }

    private function assertAvailable(): void
    {
        if (! Monetization::isEnabled()) {
            throw new BillingUnavailable('Paid plans are not on sale yet: every feature is unlocked for free for now.');
        }
        if (! $this->stripe->configured()) {
            throw new BillingUnavailable('Payments are not set up yet. Please try again later.');
        }
    }
}
