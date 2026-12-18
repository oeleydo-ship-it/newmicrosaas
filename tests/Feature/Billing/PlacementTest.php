<?php

use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('blocks purchases and hides sponsored items while monetization is off, but keeps billing pages viewable', function () {
    config(['monetization.enabled' => false]);

    $owner = User::factory()->create();
    $admin = roleUser('admin');
    $product = Product::factory()->published()->create(['owner_id' => $owner->id]);

    // Even if an active placement row exists in DB, flag off suppresses it everywhere.
    SponsoredPlacement::create([
        'product_id' => $product->id,
        'user_id' => $owner->id,
        'slot' => 'directory',
        'status' => 'active',
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDays(5),
        'amount_minor' => 7900,
        'currency' => 'usd',
    ]);

    // Owners can see prices ("not on sale yet"), but checkout is refused and creates nothing.
    $this->actingAs($owner)->get('/owner/billing')->assertOk()
        ->assertInertia(fn ($p) => $p->where('can_purchase', false)->where('monetization_enabled', false));
    $this->actingAs($owner)->post('/owner/billing/checkout', ['product_id' => $product->id, 'plan' => 'sponsored_home'])
        ->assertSessionHasErrors('billing');
    expect(SponsoredPlacement::query()->count())->toBe(1);
    $this->post('/webhooks/stripe')->assertNotFound();
    // Admins keep access to billing history while it is switched off.
    $this->actingAs($admin)->get('/admin/featured')->assertOk();
    $this->actingAs($admin)->get('/admin/payments')->assertOk();

    $this->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->where('sponsored', []));

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('sponsored', []));
});

it('returns active sponsored placements in a separate array without merging into organic rankings', function () {
    config(['monetization.enabled' => true]);

    $owner = User::factory()->create();
    $topOrganic = Product::factory()->published()->create(['name' => 'Organic #1', 'votes_count' => 100]);
    $sponsoredProduct = Product::factory()->published()->create(['owner_id' => $owner->id, 'name' => 'Sponsored Tool', 'votes_count' => 1]);
    $expiredProduct = Product::factory()->published()->create(['name' => 'Expired Sponsor', 'votes_count' => 1]);

    SponsoredPlacement::create([
        'product_id' => $sponsoredProduct->id,
        'user_id' => $owner->id,
        'slot' => 'directory',
        'status' => 'active',
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDays(5),
        'amount_minor' => 7900,
        'currency' => 'usd',
    ]);

    SponsoredPlacement::create([
        'product_id' => $expiredProduct->id,
        'slot' => 'directory',
        'status' => 'active',
        'starts_at' => now()->subDays(10),
        'ends_at' => now()->subDay(),
        'amount_minor' => 7900,
        'currency' => 'usd',
    ]);

    $this->get('/products?sort=popular')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Index')
            ->where('products.data.0.id', $topOrganic->id)
            ->has('sponsored', 1)
            ->where('sponsored.0.id', $sponsoredProduct->id)
            ->where('sponsored.0.is_sponsored', true));

    // Owner billing & Admin billing pages render cleanly when enabled.
    $this->actingAs($owner)->get('/owner/billing')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Owner/Billing'));
    $admin = roleUser('admin');
    $this->actingAs($admin)->get('/admin/featured')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Featured'));
    $this->actingAs($admin)->get('/admin/payments')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Admin/Payments'));
});
