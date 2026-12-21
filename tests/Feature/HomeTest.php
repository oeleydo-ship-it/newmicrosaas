<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Discovery\Services\TrendingRecomputer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => HomeFeed::forget());

it('renders empty states with an empty database', function () {
    Illuminate\Support\Facades\DB::table('categories')->delete(); // a migration adds the default categories
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Home')
        ->where('feed.featured', [])
        ->where('feed.recent', [])
        ->where('feed.topRated', [])
        ->where('feed.todayLaunches', [])
        ->where('feed.categories', [])
        ->where('feed.trending.all', [])
        ->where('feed.trending.today', []));
});

it('only ever lists published products', function () {
    $pub = Product::factory()->published()->create(['name' => 'Visible One', 'is_featured' => true]);
    foreach ([ProductStatus::Draft, ProductStatus::Pending, ProductStatus::Rejected, ProductStatus::Suspended] as $s) {
        Product::factory()->status($s)->create(['is_featured' => true, 'published_at' => now(), 'votes_count' => 99]);
    }
    Product::factory()->published()->create(['name' => 'Trashed'])->delete();

    app(TrendingRecomputer::class)->run();
    $feed = HomeFeed::build();

    foreach (['featured', 'recent'] as $section) {
        expect(collect($feed[$section])->pluck('id')->all())->toBe([$pub->id]);
    }
    expect(collect($feed['trending']['all'])->pluck('id')->all())->toBe([$pub->id]);
    expect($feed['todayLaunches'])->toBe([]);
});

it('orders trending by the stored decayed score, not raw vote totals', function () {
    $old = Product::factory()->published()->create(['votes_count' => 50, 'published_at' => now()->subDays(100)]);
    $a = Product::factory()->published()->create(['votes_count' => 5, 'published_at' => now()->subHour()]);
    $b = Product::factory()->published()->create(['votes_count' => 9, 'published_at' => now()->subHours(2)]);
    foreach ([[$old, 50, 100 * 24], [$a, 5, 1], [$b, 9, 2]] as [$p, $n, $h]) {
        for ($i = 0; $i < $n; $i++) {
            DB::table('product_votes')->insert(['user_id' => User::factory()->create()->id, 'product_id' => $p->id, 'created_at' => now()->subHours($h)]);
        }
    }
    app(TrendingRecomputer::class)->run();

    $feed = HomeFeed::build();

    expect(collect($feed['trending']['week'])->pluck('id')->all())->toBe([$b->id, $a->id]);
    expect(collect($feed['trending']['all'])->pluck('id')->all())->toBe([$b->id, $a->id, $old->id]);
});

it('lists top rated products only when they have reviews', function () {
    $good = Product::factory()->published()->create(['rating_avg' => 4.8, 'reviews_count' => 10, 'weighted_rating' => 4.5]);
    Product::factory()->published()->create(['rating_avg' => null, 'reviews_count' => 0]);

    expect(collect(HomeFeed::build()['topRated'])->pluck('id')->all())->toBe([$good->id]);
});

it('counts only published products in popular categories', function () {
    $cat = Category::factory()->create(['name' => 'Writing']);
    Category::factory()->create(['name' => 'Empty']);
    $cat->products()->attach([
        Product::factory()->published()->create()->id,
        Product::factory()->create()->id,
    ]);

    $cats = collect(HomeFeed::build()['categories']);

    expect($cats->firstWhere('name', 'Writing')['products_count'])->toBe(1);
});

it('caches the feed and invalidates it when a product is published', function () {
    expect(HomeFeed::build()['recent'])->toBe([]);
    expect(Cache::has(HomeFeed::KEY))->toBeTrue();

    $p = Product::factory()->create(['name' => 'Soon']);
    expect(HomeFeed::build()['recent'])->toBe([]);

    $p->update(['status' => ProductStatus::Published, 'published_at' => now()]);

    expect(Cache::has(HomeFeed::KEY))->toBeFalse();
    expect(collect(HomeFeed::build()['recent'])->pluck('id')->all())->toBe([$p->id]);

    $p->delete();
    expect(HomeFeed::build()['recent'])->toBe([]);
    $p->restore();
    expect(HomeFeed::build()['recent'])->toHaveCount(1);
});

it('keeps products without a meaningful weighted rating out of Top Rated', function () {
    Product::factory()->published()->create(['rating_avg' => 5.0, 'reviews_count' => 1, 'weighted_rating' => null]);
    Product::factory()->published()->create(['rating_avg' => 5.0, 'reviews_count' => 2, 'weighted_rating' => 4.9]);
    $ok = Product::factory()->published()->create(['rating_avg' => 4.7, 'reviews_count' => 200, 'weighted_rating' => 4.6]);

    expect(collect(HomeFeed::build()['topRated'])->pluck('id')->all())->toBe([$ok->id]);
});

it('refreshes category counts when categories are attached or detached', function () {
    $cat = Category::factory()->create();
    $p = Product::factory()->published()->create();
    expect(HomeFeed::build()['categories'][0]['products_count'])->toBe(0);

    $p->syncCategories([$cat->id]);
    $feed = HomeFeed::build();
    expect($feed['categories'][0]['products_count'])->toBe(1)
        ->and($feed['recent'][0]['category']['slug'])->toBe($cat->slug);

    $p->syncCategories([]);
    expect(HomeFeed::build()['categories'][0]['products_count'])->toBe(0);
});

it('stores a relative logo url in the cached payload', function () {
    Product::factory()->published()->create(['logo_path' => 'logos/a.png']);

    expect(HomeFeed::build()['recent'][0]['logo_url'])->toBe('/storage/logos/a.png');
});
