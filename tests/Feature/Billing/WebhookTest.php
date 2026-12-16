<?php

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\StripeSignatureVerifier;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config([
        'monetization.enabled' => true,
        'monetization.stripe.webhook_secret' => 'whsec_test_secret_123',
    ]);
});

function postSignedStripeEvent(mixed $test, array $event, ?string $secret = 'whsec_test_secret_123')
{
    $payload = json_encode($event, JSON_THROW_ON_ERROR);
    $sig = $secret !== null ? StripeSignatureVerifier::sign($payload, $secret) : 't=123,v1=bad';

    return $test->call(
        'POST',
        '/webhooks/stripe',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $sig],
        $payload,
    );
}

it('rejects bad or missing Stripe-Signature headers with 400', function () {
    $event = ['id' => 'evt_bad_1', 'type' => 'checkout.session.completed', 'data' => ['object' => []]];

    postSignedStripeEvent($this, $event, 'wrong_secret')->assertStatus(400);
    postSignedStripeEvent($this, $event, null)->assertStatus(400);

    expect(DB::table('stripe_events')->count())->toBe(0);
});

it('activates a sponsored placement on checkout.session.completed and processes replayed events only once', function () {
    $owner = User::factory()->create();
    $product = Product::factory()->published()->create(['owner_id' => $owner->id]);
    $placement = SponsoredPlacement::create([
        'product_id' => $product->id,
        'user_id' => $owner->id,
        'slot' => 'home',
        'status' => 'pending',
        'amount_minor' => 9900,
        'currency' => 'usd',
    ]);

    $event = [
        'id' => 'evt_checkout_001',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_test_001',
                'payment_intent' => 'pi_test_001',
                'amount_total' => 9900,
                'currency' => 'usd',
                'metadata' => [
                    'user_id' => (string) $owner->id,
                    'product_id' => (string) $product->id,
                    'placement_id' => (string) $placement->id,
                    'plan' => 'sponsored_home',
                ],
            ],
        ],
    ];

    postSignedStripeEvent($this, $event)
        ->assertOk()
        ->assertJson(['received' => true, 'processed' => true, 'duplicate' => false]);

    expect($placement->fresh()->status)->toBe('active')
        ->and($placement->fresh()->starts_at)->not->toBeNull()
        ->and($placement->fresh()->ends_at)->not->toBeNull()
        ->and(Payment::count())->toBe(1)
        ->and(Payment::sole()->amount_minor)->toBe(9900)
        ->and(Payment::sole()->currency)->toBe('usd')
        ->and(Payment::sole()->status)->toBe('succeeded');

    // Replay the exact same event_id -> idempotent no-op!
    postSignedStripeEvent($this, $event)
        ->assertOk()
        ->assertJson(['received' => true, 'processed' => false, 'duplicate' => true]);

    expect(Payment::count())->toBe(1)
        ->and(DB::table('stripe_events')->where('event_id', 'evt_checkout_001')->count())->toBe(1);
});

it('deactivates subscription and linked sponsored placement when subscription is canceled', function () {
    $owner = User::factory()->create();
    $product = Product::factory()->published()->create(['owner_id' => $owner->id]);

    $checkoutEvent = [
        'id' => 'evt_sub_start_1',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_sub_1',
                'subscription' => 'sub_test_123',
                'amount_total' => 2900,
                'currency' => 'usd',
                'metadata' => [
                    'user_id' => (string) $owner->id,
                    'product_id' => (string) $product->id,
                    'plan' => 'owner_pro',
                ],
            ],
        ],
    ];

    postSignedStripeEvent($this, $checkoutEvent)->assertOk();

    $sub = Subscription::sole();
    $placement = SponsoredPlacement::sole();
    expect($sub->isActive())->toBeTrue()
        ->and($placement->status)->toBe('active');

    $cancelEvent = [
        'id' => 'evt_sub_cancel_1',
        'type' => 'customer.subscription.deleted',
        'data' => [
            'object' => [
                'id' => 'sub_test_123',
                'status' => 'canceled',
            ],
        ],
    ];

    postSignedStripeEvent($this, $cancelEvent)->assertOk();

    expect($sub->fresh()->status)->toBe('canceled')
        ->and($sub->fresh()->isActive())->toBeFalse()
        ->and($placement->fresh()->status)->toBe('canceled');
});
