<?php

use App\Domain\Analytics\Actions\PruneAnalytics;
use App\Domain\Analytics\Jobs\AggregateAnalytics;
use App\Domain\Analytics\Jobs\TrackEvent;
use App\Domain\Analytics\Services\VisitorHasher;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

it('shows an owner only their own products analytics and blocks viewing another owner product with 403', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $prodA = Product::factory()->published()->create(['owner_id' => $ownerA->id, 'slug' => 'prod-a']);
    $prodB = Product::factory()->published()->create(['owner_id' => $ownerB->id, 'slug' => 'prod-b']);

    $today = now('UTC')->toDateString();
    DB::table('analytics_daily_aggregates')->insert([
        ['product_id' => $prodA->id, 'date' => $today, 'views' => 42, 'unique_visitors' => 30, 'outbound_clicks' => 7, 'updated_at' => now()],
        ['product_id' => $prodB->id, 'date' => $today, 'views' => 999, 'unique_visitors' => 888, 'outbound_clicks' => 777, 'updated_at' => now()],
    ]);

    $this->actingAs($ownerA)->get('/owner/analytics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Owner/Analytics')
            ->where('totals.views', 42)
            ->where('totals.unique_visitors', 30)
            ->where('totals.outbound_clicks', 7));

    $this->actingAs($ownerA)->get("/owner/analytics?product={$prodB->slug}")->assertForbidden();
});

it('outbound click endpoint queues a PII-free TrackEvent and redirects strictly to the stored product URL', function () {
    Queue::fake();
    $product = Product::factory()->published()->create([
        'slug' => 'safe-redirect-tool',
        'website_url' => 'https://safe-tool.example/pricing',
    ]);

    // Attempting to supply an open-redirect query param must be ignored.
    $this->get('/go/safe-redirect-tool?url=https://evil.example&redirect=https://evil.example')
        ->assertStatus(302)
        ->assertRedirect('https://safe-tool.example/pricing');

    Queue::assertPushed(TrackEvent::class, function (TrackEvent $job) use ($product) {
        return $job->productId === $product->id
            && $job->eventType === TrackEvent::OUTBOUND_CLICK
            && strlen($job->visitorHash) === 64
            && ! str_contains($job->visitorHash, '127.0.0.1');
    });

    // Unpublished product returns 404.
    $draft = Product::factory()->create(['slug' => 'draft-tool', 'website_url' => 'https://draft.example']);
    $this->get('/go/draft-tool')->assertNotFound();
});

it('aggregates daily analytics idempotently and prunes events older than configured retention', function () {
    $product = Product::factory()->published()->create();
    $day = CarbonImmutable::parse('2026-10-15 12:00:00', 'UTC');
    $h1 = VisitorHasher::hash('203.0.113.1', 'Mozilla', $day);
    $h2 = VisitorHasher::hash('203.0.113.2', 'Safari', $day);

    // Same visitor twice + second visitor once + 1 outbound click on 2026-10-15.
    TrackEvent::dispatchSync($product->id, TrackEvent::PAGE_VIEW, $h1, '2026-10-15T10:00:00Z');
    TrackEvent::dispatchSync($product->id, TrackEvent::PAGE_VIEW, $h1, '2026-10-15T11:00:00Z');
    TrackEvent::dispatchSync($product->id, TrackEvent::PAGE_VIEW, $h2, '2026-10-15T12:00:00Z');
    TrackEvent::dispatchSync($product->id, TrackEvent::OUTBOUND_CLICK, $h2, '2026-10-15T12:05:00Z');

    // Run AggregateAnalytics twice -> identical result.
    $job = new AggregateAnalytics('2026-10-15');
    expect($job->handle())->toBe(1)
        ->and($job->handle())->toBe(1);

    $row = DB::table('analytics_daily_aggregates')
        ->where('product_id', $product->id)
        ->whereDate('date', '2026-10-15')
        ->first();

    expect($row->views)->toBe(3)
        ->and($row->unique_visitors)->toBe(2)
        ->and($row->outbound_clicks)->toBe(1)
        ->and(DB::table('analytics_daily_aggregates')->count())->toBe(1);

    // Retention pruning: set retention to 30 days, add a recent event on 2026-12-01, prune as of 2026-12-10.
    DB::table('platform_settings')->updateOrInsert(
        ['key' => 'analytics_retention_days'],
        ['value' => '30', 'created_at' => now(), 'updated_at' => now()],
    );
    TrackEvent::dispatchSync($product->id, TrackEvent::PAGE_VIEW, $h1, '2026-12-01T10:00:00Z');

    $pruned = app(PruneAnalytics::class)->handle(CarbonImmutable::parse('2026-12-10 00:00:00', 'UTC'));
    expect($pruned)->toBe(4)
        ->and(DB::table('analytics_events')->count())->toBe(1);
});
