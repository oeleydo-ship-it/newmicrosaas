<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Billing\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Idempotently processes verified Stripe webhook events.
 * Claims `event_id` in `stripe_events` via ON CONFLICT DO NOTHING inside the same transaction so
 * replayed webhooks are guaranteed to be processed at most once.
 */
final class StripeWebhookProcessor
{
    /**
     * @param  array<string, mixed>  $event
     * @return array{processed: bool, duplicate: bool, type: string}
     */
    public function process(array $event): array
    {
        $eventId = (string) ($event['id'] ?? '');
        $type = (string) ($event['type'] ?? '');
        $object = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];

        if ($eventId === '' || $type === '') {
            return ['processed' => false, 'duplicate' => false, 'type' => $type];
        }

        return DB::transaction(function () use ($eventId, $type, $object) {
            $claimed = DB::affectingStatement(
                'insert into stripe_events (event_id, type, processed_at) values (?, ?, ?) on conflict (event_id) do nothing',
                [$eventId, $type, now()],
            ) === 1;

            if (! $claimed) {
                return ['processed' => false, 'duplicate' => true, 'type' => $type];
            }

            match ($type) {
                'checkout.session.completed' => $this->handleCheckoutCompleted($object),
                'customer.subscription.deleted' => $this->handleSubscriptionCanceled($object),
                'customer.subscription.updated' => $this->handleSubscriptionUpdated($object),
                'invoice.payment_failed' => $this->handlePaymentFailed($object),
                default => null,
            };

            return ['processed' => true, 'duplicate' => false, 'type' => $type];
        });
    }

    /** @param array<string, mixed> $session */
    private function handleCheckoutCompleted(array $session): void
    {
        $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $sessionId = isset($session['id']) ? (string) $session['id'] : null;
        $paymentIntentId = isset($session['payment_intent']) && is_string($session['payment_intent']) ? $session['payment_intent'] : null;
        $amountMinor = max(0, (int) ($session['amount_total'] ?? 0));
        $currency = strtolower((string) ($session['currency'] ?? config('monetization.currency', 'usd')));
        $userId = isset($metadata['user_id']) && is_numeric($metadata['user_id']) ? (int) $metadata['user_id'] : null;
        $productId = isset($metadata['product_id']) && is_numeric($metadata['product_id']) ? (int) $metadata['product_id'] : null;
        $planKey = isset($metadata['plan']) ? (string) $metadata['plan'] : null;
        $placementId = isset($metadata['placement_id']) && is_numeric($metadata['placement_id']) ? (int) $metadata['placement_id'] : null;
        $now = CarbonImmutable::now('UTC');

        $payment = Payment::query()->updateOrCreate(
            $sessionId ? ['stripe_session_id' => $sessionId] : ['stripe_payment_intent_id' => $paymentIntentId ?? uniqid('pi_', true)],
            [
                'user_id' => $userId,
                'product_id' => $productId,
                'stripe_payment_intent_id' => $paymentIntentId,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
                'status' => 'succeeded',
                'description' => $planKey ? self::planName($planKey) : 'Stripe checkout',
                'paid_at' => $now,
            ],
        );

        // Subscription checkout?
        $stripeSubId = isset($session['subscription']) && is_string($session['subscription']) ? $session['subscription'] : null;
        $subscription = null;
        if ($stripeSubId !== null && $userId !== null) {
            $subscription = Subscription::query()->updateOrCreate(
                ['stripe_subscription_id' => $stripeSubId],
                [
                    'user_id' => $userId,
                    'product_id' => $productId,
                    'plan' => $planKey ?? 'owner_pro',
                    'status' => 'active',
                    'amount_minor' => $amountMinor,
                    'currency' => $currency,
                    'stripe_customer_id' => isset($session['customer']) && is_string($session['customer']) ? $session['customer'] : null,
                    'current_period_end' => $now->addMonth(),
                    'canceled_at' => null,
                    'cancel_at_period_end' => false,
                ],
            );
            $this->afterCommit(fn () => \App\Domain\Billing\Events\BillingUpdated::dispatch($userId));
        }

        // Owner plan subscriptions are not sponsored placements.
        if (($metadata['kind'] ?? null) === 'owner_subscription') {
            return;
        }

        // Activate existing pending placement or create one if product_id + slot/plan metadata present.
        // The duration bought is pinned in the checkout metadata, so a later price/plan edit cannot change it.
        $durationDays = isset($metadata['duration_days']) && is_numeric($metadata['duration_days'])
            ? max(1, (int) $metadata['duration_days'])
            : (int) (($planKey !== null ? PlanCatalog::find($planKey)['duration_days'] ?? null : null) ?: 7);
        if ($placementId !== null) {
            $placement = SponsoredPlacement::query()->find($placementId);
            if ($placement !== null) {
                $placement->forceFill([
                    'payment_id' => $payment->id,
                    'subscription_id' => $subscription?->id,
                    'status' => 'active',
                    'starts_at' => $now,
                    'ends_at' => $subscription ? $now->addMonth() : $now->addDays($durationDays),
                    'amount_minor' => $amountMinor ?: $placement->amount_minor,
                    'currency' => $currency,
                ])->save();

                return;
            }
        }

        if ($productId !== null) {
            $slot = (string) ($metadata['slot'] ?? ($planKey !== null ? PlanCatalog::find($planKey)['slot'] ?? null : null) ?? 'directory');
            SponsoredPlacement::query()->create([
                'product_id' => $productId,
                'user_id' => $userId,
                'payment_id' => $payment->id,
                'subscription_id' => $subscription?->id,
                'slot' => $slot,
                'status' => 'active',
                'starts_at' => $now,
                'ends_at' => $subscription ? $now->addMonth() : $now->addDays($durationDays),
                'amount_minor' => $amountMinor,
                'currency' => $currency,
            ]);
        }
    }

    /** @param array<string, mixed> $sub */
    private function handleSubscriptionCanceled(array $sub): void
    {
        $stripeSubId = (string) ($sub['id'] ?? '');
        if ($stripeSubId === '') {
            return;
        }

        $subscription = Subscription::query()->where('stripe_subscription_id', $stripeSubId)->first();
        if ($subscription === null) {
            return;
        }

        $now = now();
        $subscription->forceFill([
            'status' => 'canceled',
            'canceled_at' => $now,
            'current_period_end' => $now,
        ])->save();
        $userId = (int) $subscription->user_id;
        $this->afterCommit(fn () => \App\Domain\Billing\Events\BillingUpdated::dispatch($userId));

        // Deactivate any active sponsored placements tied to this subscription.
        SponsoredPlacement::query()
            ->where('subscription_id', $subscription->id)
            ->where('status', 'active')
            ->update(['status' => 'canceled', 'ends_at' => $now, 'updated_at' => $now]);
    }

    /** @param array<string, mixed> $sub */
    private function handleSubscriptionUpdated(array $sub): void
    {
        $status = (string) ($sub['status'] ?? '');
        if (in_array($status, ['canceled', 'unpaid', 'incomplete_expired'], true)) {
            $this->handleSubscriptionCanceled($sub);

            return;
        }

        $stripeSubId = (string) ($sub['id'] ?? '');
        if ($stripeSubId === '') {
            return;
        }

        $update = ['status' => $status !== '' ? $status : 'active'];
        // Newer API versions moved current_period_end onto the subscription items.
        $periodEnd = $sub['current_period_end'] ?? ($sub['items']['data'][0]['current_period_end'] ?? null);
        if (is_numeric($periodEnd)) {
            $update['current_period_end'] = CarbonImmutable::createFromTimestampUTC((int) $periodEnd);
        }
        if (array_key_exists('cancel_at_period_end', $sub)) {
            $cancel = (bool) $sub['cancel_at_period_end'];
            $update['cancel_at_period_end'] = $cancel;
            $update['canceled_at'] = $cancel ? CarbonImmutable::now('UTC') : null;
        }
        if (isset($sub['customer']) && is_string($sub['customer'])) {
            $update['stripe_customer_id'] = $sub['customer'];
        }

        Subscription::query()->where('stripe_subscription_id', $stripeSubId)->update($update);
        $userId = Subscription::query()->where('stripe_subscription_id', $stripeSubId)->value('user_id');
        if ($userId) {
            $this->afterCommit(fn () => \App\Domain\Billing\Events\BillingUpdated::dispatch((int) $userId));
        }
    }

    public static function planName(string $planKey): string
    {
        return (string) (PlanCatalog::find($planKey)['name'] ?? $planKey);
    }

    private function afterCommit(\Closure $callback): void
    {
        \Illuminate\Support\Facades\DB::afterCommit($callback);
    }

    /** @param array<string, mixed> $invoice */
    private function handlePaymentFailed(array $invoice): void
    {
        $stripeSubId = isset($invoice['subscription']) && is_string($invoice['subscription']) ? $invoice['subscription'] : '';
        if ($stripeSubId !== '') {
            Subscription::query()->where('stripe_subscription_id', $stripeSubId)->update(['status' => 'past_due']);
        }
    }
}
