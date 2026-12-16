<?php

use App\Domain\Catalog\Actions\ApproveProduct;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductChangelog;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;

it('auto-creates a linked Product Launches forum thread when a product is approved and renders it on the product page', function () {
    $founder = roleUser('user', ['email_verified_at' => now()]);
    $admin = roleUser('super_admin', ['email_verified_at' => now()]);

    $product = Product::factory()->create([
        'name' => 'PulseStack',
        'tagline' => 'Fast uptime alerts for indie SaaS',
        'status' => ProductStatus::Pending,
        'submitted_by' => $founder->id,
        'owner_id' => $founder->id,
        'status_badges' => ['beta_testers', 'open_affiliates'],
    ]);

    app(ApproveProduct::class)->handle($admin, $product);

    $product->refresh();
    expect($product->status)->toBe(ProductStatus::Published);
    expect($product->forum_thread_id)->not->toBeNull();

    $thread = ForumPost::query()->find($product->forum_thread_id);
    expect($thread)->not->toBeNull();
    expect($thread->product_id)->toBe($product->id);
    expect($thread->user_id)->toBe($founder->id);
    expect($thread->title)->toBe('Discuss PulseStack — Fast uptime alerts for indie SaaS');
    expect($thread->topic?->slug)->toBe('product-launches');

    // Inline reply to the linked forum thread works
    $replyUser = roleUser('user', ['email_verified_at' => now()]);
    $this->actingAs($replyUser)
        ->post("/forum/{$thread->slug}/comments", ['body' => 'Congrats on the launch!'])
        ->assertRedirect();

    expect($thread->fresh()->comments_count)->toBe(1);

    // Product detail page loads cleanly with linked thread
    $this->get("/products/{$product->slug}")->assertOk();
});

it('filters both directory and forum by founder status badges', function () {
    $user = roleUser('user', ['email_verified_at' => now()]);

    $p1 = Product::factory()->create([
        'name' => 'BetaApp',
        'status' => ProductStatus::Published,
        'status_badges' => ['beta_testers'],
    ]);
    Product::factory()->create([
        'name' => 'OtherApp',
        'status' => ProductStatus::Published,
        'status_badges' => ['open_acquisition'],
    ]);

    $this->get('/products?badge=beta_testers')
        ->assertOk()
        ->assertSee('BetaApp')
        ->assertDontSee('OtherApp');

    $topic = ForumTopic::query()->firstOrCreate(
        ['slug' => 'product-launches'],
        ['name' => 'Product Launches', 'sort_order' => 0]
    );

    $this->actingAs($user)
        ->post('/forum', [
            'topic_id' => $topic->id,
            'title' => 'Please roast my landing page hero',
            'body' => 'Looking for honest conversion feedback on our new homepage.',
            'status_badges' => ['roast_landing'],
        ])
        ->assertRedirect();

    $this->get('/forum?badge=roast_landing')
        ->assertOk()
        ->assertSee('Please roast my landing page hero');
});

it('allows only product owners/founders to post changelogs and updates last_activity_at for Recently Updated', function () {
    $founder = roleUser('user', ['email_verified_at' => now()]);
    $stranger = roleUser('user', ['email_verified_at' => now()]);

    $product = Product::factory()->create([
        'name' => 'ShipLog',
        'status' => ProductStatus::Published,
        'owner_id' => $founder->id,
        'last_activity_at' => now()->subDays(5),
    ]);

    // Stranger gets 403
    $this->actingAs($stranger)
        ->post("/products/{$product->slug}/changelogs", [
            'version' => 'v1.2',
            'title' => 'Unauthorized update',
            'body' => 'Should be forbidden for non-owners.',
        ])
        ->assertForbidden();

    // Founder succeeds
    $this->actingAs($founder)
        ->post("/products/{$product->slug}/changelogs", [
            'version' => 'v2.0.0',
            'title' => 'Added Slack webhooks and dark mode',
            'body' => 'Shipped real-time Slack notifications and a crisp dark theme.',
        ])
        ->assertRedirect();

    $entry = ProductChangelog::query()->where('product_id', $product->id)->first();
    expect($entry)->not->toBeNull();
    expect($entry->version)->toBe('v2.0.0');
    expect($product->fresh()->last_activity_at->gt(now()->subMinute()))->toBeTrue();

    HomeFeed::forget();
    $feed = HomeFeed::build();
    expect($feed['recentlyUpdated'][0]['id'])->toBe($product->id);
});
