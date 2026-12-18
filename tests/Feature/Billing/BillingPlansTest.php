<?php

use App\Domain\Billing\Models\BillingPlan;
use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Services\PlanCatalog;
use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Billing\Services\StripeSignatureVerifier;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Cache::flush();
    PlanCatalog::flush();
    config([
        'monetization.enabled' => true,
        'monetization.stripe.secret' => 'sk_test_x',
        'monetization.stripe.webhook_secret' => 'whsec_plans_test',
    ]);
});

function planEditPayload(BillingPlan $plan, array $overrides = []): array
{
    return array_replace_recursive([
        'name' => $plan->name,
        'tagline' => $plan->tagline,
        'price' => number_format($plan->amount_minor / 100, 2, '.', ''),
        'currency' => $plan->currency,
        'interval' => $plan->interval ?? 'month',
        'duration_days' => $plan->duration_days ?? 7,
        'slot' => $plan->slot ?? 'home',
        'is_active' => $plan->is_active,
        'is_popular' => $plan->is_popular,
        'sort_order' => $plan->sort_order,
        'features' => $plan->features ?? [],
    ], $overrides);
}

function ownedPublishedProduct(User $owner): Product
{
    return Product::factory()->create(['owner_id' => $owner->id, 'status' => ProductStatus::Published, 'published_at' => now()]);
}

it('seeds the plans from config so prices are unchanged after migrating', function () {
    expect(BillingPlan::query()->where('key', 'owner_pro')->value('amount_minor'))->toBe(2900)
        ->and(BillingPlan::query()->where('key', 'sponsored_home')->value('duration_days'))->toBe(7)
        ->and(BillingPlan::query()->where('kind', 'free')->count())->toBe(1)
        ->and(array_keys(PlanCatalog::subscriptionPlans()))->toBe(['starter', 'owner_pro', 'business']);
});

it('lets only super admins manage plans', function () {
    $this->actingAs(roleUser('admin'))->get('/admin/billing/plans')->assertForbidden();
    $this->actingAs(roleUser('user'))->get('/admin/billing/plans')->assertForbidden();

    $this->actingAs(roleUser('super_admin'))->get('/admin/billing/plans')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('Admin/Billing/Plans')->has('plans', 6));
});

it('applies an edited price and features to checkout, pricing and plan features', function () {
    $plan = BillingPlan::query()->where('key', 'starter')->firstOrFail();
    $features = $plan->features;
    $features['uptime_monitors_max'] = 3;

    $this->actingAs(roleUser('super_admin'))
        ->put("/admin/billing/plans/{$plan->id}", planEditPayload($plan, ['price' => '12.50', 'features' => $features]))
        ->assertSessionHasNoErrors()->assertRedirect('/admin/billing/plans');

    expect($plan->fresh()->amount_minor)->toBe(1250);

    $this->get('/pricing')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Pricing')
        ->where('plans.1.key', 'starter')
        ->where('plans.1.amount_formatted', '$12.50')
        ->where('plans.1.features.uptime_monitors_max', 3));

    Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1'])]);
    $buyer = roleUser('user');
    $this->actingAs($buyer)->post('/dashboard/billing/checkout', ['plan' => 'starter'], ['X-Inertia' => 'true'])->assertStatus(409);
    Http::assertSent(function ($request) {
        parse_str($request->body(), $p);

        return $p['line_items'][0]['price_data']['unit_amount'] === '1250';
    });

    Subscription::query()->create(['stripe_subscription_id' => 'sub_'.uniqid(), 'user_id' => $buyer->id, 'plan' => 'starter', 'status' => 'active', 'amount_minor' => 1250, 'currency' => 'usd', 'current_period_end' => now()->addMonth()]);
    expect(app(PlanFeatures::class)->for($buyer)['uptime_monitors_max'])->toBe(3);
});

it('validates prices, keys and feature values', function () {
    $plan = BillingPlan::query()->where('key', 'starter')->firstOrFail();
    $admin = roleUser('super_admin');

    $this->actingAs($admin)->put("/admin/billing/plans/{$plan->id}", planEditPayload($plan, ['price' => '0.10']))
        ->assertSessionHasErrors('price');
    $this->actingAs($admin)->put("/admin/billing/plans/{$plan->id}", planEditPayload($plan, ['features' => ['social_proof_features' => ['not_a_feature']]]))
        ->assertSessionHasErrors('features.social_proof_features.0');
    $this->actingAs($admin)->post('/admin/billing/plans', ['kind' => 'subscription', 'key' => 'free'] + planEditPayload($plan))
        ->assertSessionHasErrors('key');
    $this->actingAs($admin)->post('/admin/billing/plans', ['kind' => 'subscription', 'key' => 'Bad Key!'] + planEditPayload($plan))
        ->assertSessionHasErrors('key');
});

it('creates a sponsored plan, hides it when toggled off, and keeps bought plans from being deleted', function () {
    $admin = roleUser('super_admin');

    $this->actingAs($admin)->post('/admin/billing/plans', [
        'kind' => 'sponsored', 'key' => 'home_30', 'name' => 'Homepage 30 days', 'price' => '299', 'currency' => 'usd',
        'duration_days' => 30, 'slot' => 'home', 'is_active' => true, 'sort_order' => 20,
    ])->assertSessionHasNoErrors();

    $plan = BillingPlan::query()->where('key', 'home_30')->firstOrFail();
    expect($plan->amount_minor)->toBe(29900)->and(PlanCatalog::sponsoredPlans())->toHaveKey('home_30');

    $this->actingAs($admin)->post("/admin/billing/plans/{$plan->id}/toggle")->assertRedirect();
    expect(PlanCatalog::sponsoredPlans())->not->toHaveKey('home_30');

    $starter = BillingPlan::query()->where('key', 'starter')->firstOrFail();
    Subscription::query()->create(['stripe_subscription_id' => 'sub_'.uniqid(), 'user_id' => roleUser('user')->id, 'plan' => 'starter', 'status' => 'active', 'amount_minor' => 900, 'currency' => 'usd']);
    $this->actingAs($admin)->delete("/admin/billing/plans/{$starter->id}")->assertSessionHasErrors('plan');
    expect($starter->fresh())->not->toBeNull();

    $this->actingAs($admin)->delete("/admin/billing/plans/{$plan->id}")->assertRedirect('/admin/billing/plans');
    expect(BillingPlan::query()->where('key', 'home_30')->exists())->toBeFalse();
});

it('keeps features for subscribers of a hidden plan', function () {
    BillingPlan::query()->where('key', 'business')->update(['is_active' => false]);
    PlanCatalog::flush();
    $user = roleUser('user');
    Subscription::query()->create(['stripe_subscription_id' => 'sub_'.uniqid(), 'user_id' => $user->id, 'plan' => 'business', 'status' => 'active', 'amount_minor' => 7900, 'currency' => 'usd', 'current_period_end' => now()->addMonth()]);

    expect(PlanCatalog::subscriptionPlans())->not->toHaveKey('business')
        ->and(app(PlanFeatures::class)->for($user)['plan'])->toBe('business');
});

it('sells a sponsored placement through Stripe Checkout and activates it from the webhook', function () {
    Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_sp', 'url' => 'https://checkout.stripe.com/c/pay/cs_sp'])]);
    $owner = roleUser('user');
    $product = ownedPublishedProduct($owner);

    $this->actingAs($owner)->post('/owner/billing/checkout', ['product_id' => $product->id, 'plan' => 'sponsored_home'], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/pay/cs_sp');

    $placement = SponsoredPlacement::query()->sole();
    expect($placement->status)->toBe('pending')->and($placement->slot)->toBe('home');

    $metadata = null;
    Http::assertSent(function ($request) use (&$metadata) {
        parse_str($request->body(), $p);
        $metadata = $p['metadata'];

        return $p['mode'] === 'payment' && $p['line_items'][0]['price_data']['unit_amount'] === '9900' && ! isset($p['line_items'][0]['price_data']['recurring']);
    });

    // The price changing after checkout must not change what was bought.
    BillingPlan::query()->where('key', 'sponsored_home')->update(['duration_days' => 30]);
    PlanCatalog::flush();

    $payload = json_encode(['id' => 'evt_sp_1', 'type' => 'checkout.session.completed', 'data' => ['object' => [
        'id' => 'cs_sp', 'payment_intent' => 'pi_sp', 'amount_total' => 9900, 'currency' => 'usd', 'metadata' => $metadata,
    ]]]);
    $this->call('POST', '/webhooks/stripe', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => StripeSignatureVerifier::sign($payload, 'whsec_plans_test'),
    ], $payload)->assertOk();

    $placement->refresh();
    expect($placement->status)->toBe('active')
        ->and((int) round($placement->starts_at->diffInDays($placement->ends_at)))->toBe(7);

    $this->get('/')->assertInertia(fn (Assert $p) => $p->where('sponsored.0.id', $product->id));
});

it('refuses sponsored checkout for products the user does not own, and while monetization is off', function () {
    Http::fake();
    $owner = roleUser('user');
    $other = ownedPublishedProduct(roleUser('user'));

    $this->actingAs($owner)->post('/owner/billing/checkout', ['product_id' => $other->id, 'plan' => 'sponsored_home'])
        ->assertSessionHasErrors('product_id');

    config(['monetization.enabled' => false]);
    $mine = ownedPublishedProduct($owner);
    $this->actingAs($owner)->get('/owner/billing')->assertOk()->assertInertia(fn (Assert $p) => $p->where('can_purchase', false));
    $this->actingAs($owner)->post('/owner/billing/checkout', ['product_id' => $mine->id, 'plan' => 'sponsored_home'])
        ->assertSessionHasErrors('billing');

    Http::assertNothingSent();
    expect(SponsoredPlacement::query()->count())->toBe(0);
});
