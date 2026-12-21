<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use App\Support\Security\SafeFetcher;
use Tests\Support\Ssrf\FakeDnsResolver;
use Tests\Support\Ssrf\FakeTransport;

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

    $html = '<html><body><a href="https://newmicrosaas.com/products/launchrocket">Featured on NewMicroSaaS</a></body></html>';
    app()->instance(SafeFetcher::class, new SafeFetcher(
        new FakeDnsResolver(['launchrocket.example.com' => ['93.184.216.34']]),
        new FakeTransport([['status' => 200, 'headers' => ['content-type' => 'text/html'], 'chunks' => [$html]]]),
    ));

    $this->actingAs($founder)
        ->post("/products/{$product->slug}/verify-backlink")
        ->assertRedirect();

    expect($product->fresh()->dofollow_enabled)->toBeTrue();
    expect($product->fresh()->backlink_verified_at)->not->toBeNull();
});

it('never requests an internal address when verifying a backlink', function (string $url, array $dns, array $script) {
    $founder = roleUser('user', ['email_verified_at' => now()]);
    $product = Product::factory()->create(['website_url' => $url, 'status' => ProductStatus::Published, 'owner_id' => $founder->id]);
    $transport = new FakeTransport($script);
    app()->instance(SafeFetcher::class, new SafeFetcher(new FakeDnsResolver($dns), $transport));

    $this->actingAs($founder)->post("/products/{$product->slug}/verify-backlink")->assertRedirect()->assertSessionHas('toast.variant', 'error');

    expect($transport->requests)->toHaveCount(count($script))->and($product->fresh()->dofollow_enabled)->toBeFalse();
})->with([
    'loopback' => ['http://127.0.0.1:6379/', [], []],
    'name that points to a private address' => ['https://intern.example.com', ['intern.example.com' => ['10.0.0.5']], []],
    'redirect to cloud metadata' => ['https://open.example.com', ['open.example.com' => ['93.184.216.34']], [['status' => 302, 'headers' => ['location' => 'http://169.254.169.254/latest/meta-data/']]]],
]);
