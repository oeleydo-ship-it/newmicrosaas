<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;

it('tracks real page views and outbound clicks and ranks products deterministically', function () {
    $low = Product::create([
        'name' => 'Low Engagement Tool',
        'slug' => 'low-engagement-tool',
        'tagline' => 'Low score',
        'website_url' => 'https://low.example.com',
        'status' => ProductStatus::Published->value,
        'votes_count' => 1,
        'views_count' => 2,
        'outbound_clicks_count' => 0,
        'published_at' => now(),
    ]);

    $clicksAndViews = Product::create([
        'name' => 'High Traffic Tool',
        'slug' => 'high-traffic-tool',
        'tagline' => 'High views and site clicks',
        'website_url' => 'https://traffic.example.com',
        'status' => ProductStatus::Published->value,
        'votes_count' => 2,          // 20 pts
        'outbound_clicks_count' => 10, // 30 pts
        'views_count' => 25,         // 25 pts => 75 pts total
        'published_at' => now()->subDays(2),
    ]);

    $topVoted = Product::create([
        'name' => 'Top Voted Tool',
        'slug' => 'top-voted-tool',
        'tagline' => 'Highest combined score',
        'website_url' => 'https://top.example.com',
        'status' => ProductStatus::Published->value,
        'votes_count' => 10,         // 100 pts
        'outbound_clicks_count' => 5,  // 15 pts
        'views_count' => 10,         // 10 pts => 125 pts total
        'published_at' => now()->subDays(5),
    ]);

    HomeFeed::forget();
    $feed = HomeFeed::build();
    $rankedSlugs = array_column($feed['ranked'], 'slug');

    expect(array_slice($rankedSlugs, 0, 3))->toBe([
        'top-voted-tool',
        'high-traffic-tool',
        'low-engagement-tool',
    ]);

    // Visiting product detail increments real views_count
    $this->get('/products/low-engagement-tool')->assertOk();
    $low->refresh();
    expect((int) $low->views_count)->toBe(3);

    // Clicking outbound site link increments real outbound_clicks_count
    $this->get('/go/low-engagement-tool')->assertRedirect('https://low.example.com');
    $low->refresh();
    expect((int) $low->outbound_clicks_count)->toBe(1);

    // Repeated visits from the same visitor are deduplicated
    $this->get('/products/low-engagement-tool')->assertOk();
    $low->refresh();
    expect((int) $low->views_count)->toBe(3);
});
