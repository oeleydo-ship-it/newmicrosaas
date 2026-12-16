<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use Illuminate\Support\Facades\Http;

it('serves live embeddable SVG badge, dynamic OG launch card, ISO-week leaderboard, and verifies backlinks to dofollow', function () {
    $founder = roleUser('user', ['email_verified_at' => now()]);
    $stranger = roleUser('user', ['email_verified_at' => now()]);

    $product = Product::factory()->create([
        'name' => 'LaunchRocket',
        'tagline' => 'Viral micro-SaaS growth kit',
        'website_url' => 'https://launchrocket.example.com',
        'status' => ProductStatus::Published,
        'votes_count' => 42,
        'iso_week' => now()->format('o-\WW'),
        'published_at' => now(),
        'owner_id' => $founder->id,
    ]);

    // 1. Live SVG badge
    $badge = $this->get("/badge/{$product->slug}.svg")->assertOk();
    expect($badge->headers->get('Content-Type'))->toContain('image/svg+xml');
    expect($badge->getContent())->toContain('FEATURED ON');
    expect($badge->getContent())->toContain('42');

    // 2. Dynamic 1200x630 OG card
    $og = $this->get("/og/products/{$product->slug}.png")->assertOk();
    expect($og->headers->get('Content-Type'))->toMatch('#^image/(png|svg\+xml)#');

    // 3. ISO-Week leaderboard
    HomeFeed::forget();
    $feed = HomeFeed::build();
    expect($feed['isoWeekLabel'])->toBe(now()->format('o-\WW'));
    expect(collect($feed['topThisWeek'])->pluck('id')->all())->toContain($product->id);

    // 4. Backlink verification (stranger gets 403, founder gets upgraded to dofollow)
    $this->actingAs($stranger)
        ->post("/products/{$product->slug}/verify-backlink")
        ->assertForbidden();

    Http::fake([
        'https://launchrocket.example.com' => Http::response(
            '<html><body><a href="https://newmicrosaas.com/products/launchrocket">Featured on NewMicroSaaS</a></body></html>',
            200
        ),
    ]);

    $this->actingAs($founder)
        ->post("/products/{$product->slug}/verify-backlink")
        ->assertRedirect();

    expect($product->fresh()->dofollow_enabled)->toBeTrue();
    expect($product->fresh()->backlink_verified_at)->not->toBeNull();
});
