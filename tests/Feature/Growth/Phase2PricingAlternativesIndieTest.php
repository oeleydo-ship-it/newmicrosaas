<?php

use App\Domain\Catalog\Actions\ApproveProduct;
use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;

it('stamps last_verified_at on approval and renders programmatic /alternatives/{tool-slug} SEO pages with JSON-LD', function () {
    $admin = roleUser('super_admin', ['email_verified_at' => now()]);
    $founder = roleUser('user', ['email_verified_at' => now()]);

    $product = Product::factory()->create([
        'name' => 'NoteLite',
        'tagline' => 'Fast local-first workspace',
        'status' => ProductStatus::Pending,
        'pricing_model' => PricingModel::LifetimeDeal->value,
        'starting_price' => '$29 lifetime',
        'affiliate_commission' => '30% recurring',
        'alternatives_to' => ['Notion', 'Confluence'],
        'indie_tags' => ['Solo-Founded', 'Bootstrapped', 'Open Revenue'],
        'submitted_by' => $founder->id,
        'owner_id' => $founder->id,
    ]);

    app(ApproveProduct::class)->handle($admin, $product);

    expect($product->fresh()->last_verified_at)->not->toBeNull();

    // Programmatic /alternatives/notion SEO page lists NoteLite + ItemList/SoftwareApplication JSON-LD
    $this->get('/alternatives/notion')
        ->assertOk()
        ->assertSee('NoteLite')
        ->assertSee('Best Notion Alternatives')
        ->assertSee('SoftwareApplication');

    // Product detail page shows pricing, verification, indie tags & alternatives_to
    $this->get("/products/{$product->slug}")
        ->assertOk()
        ->assertSee('$29 lifetime')
        ->assertSee('Solo-Founded');
});
