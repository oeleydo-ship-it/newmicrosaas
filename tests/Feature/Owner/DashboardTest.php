<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Owner\Models\ProductEditRequest;
use App\Domain\Owner\Models\ProductUpdate;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('publishes non-significant edits immediately and routes significant edits (name, website_url) to moderation', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $product = Product::factory()->published()->create([
        'owner_id' => $owner->id,
        'name' => 'Original Name',
        'website_url' => 'https://original.example',
        'tagline' => 'Original tagline',
        'pricing_model' => 'free',
    ]);

    // Non-owner gets 403.
    $this->actingAs($stranger)->put("/owner/products/{$product->id}", [
        'tagline' => 'Hacked tagline',
    ])->assertForbidden();

    // Non-significant edit publishes immediately.
    $this->actingAs($owner)->put("/owner/products/{$product->id}", [
        'name' => 'Original Name',
        'website_url' => 'https://original.example',
        'tagline' => 'Updated tagline immediately',
        'pricing_model' => 'freemium',
    ])->assertRedirect();

    expect($product->fresh()->tagline)->toBe('Updated tagline immediately')
        ->and($product->fresh()->pricing_model)->toBe('freemium')
        ->and(ProductEditRequest::count())->toBe(0);

    // Significant edit (name + website_url) does NOT alter live product; creates pending ProductEditRequest.
    $this->actingAs($owner)->put("/owner/products/{$product->id}", [
        'name' => 'Rebranded Name',
        'website_url' => 'https://rebranded.example',
        'tagline' => 'Updated tagline immediately',
    ])->assertRedirect();

    expect($product->fresh()->name)->toBe('Original Name')
        ->and($product->fresh()->website_url)->toBe('https://original.example');

    $req = ProductEditRequest::sole();
    expect($req->status)->toBe('pending')
        ->and($req->proposed_changes)->toBe([
            'name' => 'Rebranded Name',
            'website_url' => 'https://rebranded.example',
        ]);
});

it('lets owners post and delete product updates and renders all owner dashboard pages', function () {
    $owner = User::factory()->create();
    $product = Product::factory()->published()->create(['owner_id' => $owner->id]);

    foreach (['/owner' => 'Owner/Overview', '/owner/products' => 'Owner/Products', '/owner/analytics' => 'Owner/Analytics', '/owner/reviews' => 'Owner/Reviews', '/owner/updates' => 'Owner/Updates', '/owner/team' => 'Owner/Team', '/owner/settings' => 'Owner/Settings'] as $uri => $component) {
        $this->actingAs($owner)->get($uri)->assertOk()->assertInertia(fn (Assert $p) => $p->component($component));
    }

    $this->actingAs($owner)->post("/owner/products/{$product->id}/updates", [
        'title' => 'Release 2.0',
        'version' => 'v2.0',
        'body' => 'Major performance improvements and dark mode support.',
    ])->assertRedirect();

    $update = ProductUpdate::sole();
    expect($update->title)->toBe('Release 2.0');

    $this->actingAs($owner)->delete("/owner/updates/{$update->id}")->assertRedirect();
    expect(ProductUpdate::count())->toBe(0);
});
