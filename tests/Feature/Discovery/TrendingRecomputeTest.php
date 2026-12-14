<?php

use App\Domain\Admin\Services\Settings;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\ProductDirectoryQuery;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Models\AbuseFlag;
use App\Domain\Community\Models\Review;
use App\Domain\Discovery\Jobs\RecomputeTrending;
use App\Domain\Discovery\Services\TrendingRecomputer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Scout\EngineManager;
use Tests\Support\SpyEngine;

beforeEach(fn () => HomeFeed::forget());

function votesFor(Product $p, int $n, int $hoursAgo = 1, ?User $by = null): void
{
    for ($i = 0; $i < $n; $i++) {
        DB::table('product_votes')->insert(['user_id' => ($by ?? User::factory()->create())->id, 'product_id' => $p->id, 'created_at' => now()->subHours($hoursAgo)]);
    }
}

function recompute(?CarbonImmutable $now = null): array
{
    return app(TrendingRecomputer::class)->run($now);
}

it('scores only published, non-trashed products', function () {
    $pub = Product::factory()->published()->create();
    $draft = Product::factory()->create(['published_at' => now()]);
    $trashed = Product::factory()->published()->create();
    foreach ([$pub, $draft, $trashed] as $p) {
        votesFor($p, 3);
    }
    $trashed->delete();

    recompute();

    expect($pub->fresh()->trending_score_week)->toBeGreaterThan(0.0)
        ->and($draft->fresh()->trending_score_week)->toBe(0.0)
        ->and(Product::withTrashed()->find($trashed->id)->trending_score_week)->toBe(0.0)
        ->and($pub->fresh()->trending_scored_at)->not->toBeNull();
});

it('excludes votes from accounts with an unresolved abuse flag but counts them again once resolved', function () {
    $clean = Product::factory()->published()->create(['published_at' => now()->subYear()]);
    $dirty = Product::factory()->published()->create(['published_at' => now()->subYear()]);
    votesFor($clean, 4);
    $abuser = User::factory()->create();
    $flag = AbuseFlag::create(['user_id' => $abuser->id, 'kind' => 'vote_burst']);
    votesFor($dirty, 1, 1, $abuser);

    recompute();
    expect($clean->fresh()->trending_score_week)->toBeGreaterThan(0.0)
        ->and($dirty->fresh()->trending_score_week)->toBe(0.0);

    $flag->update(['resolved_at' => now()]);
    recompute();
    expect($dirty->fresh()->trending_score_week)->toBeGreaterThan(0.0);
});

it('counts only visible reviews for review recency', function () {
    $old = now()->subYear();
    $visible = Product::factory()->published()->create(['published_at' => $old]);
    $hidden = Product::factory()->published()->create(['published_at' => $old]);
    $deleted = Product::factory()->published()->create(['published_at' => $old]);
    $mk = fn (Product $p, array $extra = []) => DB::table('reviews')->insert(['product_id' => $p->id, 'user_id' => User::factory()->create()->id, 'rating' => 5, 'body' => str_repeat('x', 30), 'created_at' => now()->subHour(), 'updated_at' => now()->subHour()] + $extra);
    $mk($visible);
    $mk($hidden, ['hidden_at' => now()]);
    $mk($deleted, ['deleted_at' => now()]);

    recompute();

    expect($visible->fresh()->trending_score_week)->toBeGreaterThan(0.0)
        ->and($hidden->fresh()->trending_score_week)->toBe(0.0)
        ->and($deleted->fresh()->trending_score_week)->toBe(0.0);
});

it('reindexes only products whose score moved meaningfully', function () {
    SpyEngine::reset();
    app(EngineManager::class)->extend('spy', fn () => new SpyEngine);
    config(['scout.driver' => 'spy']);

    $now = CarbonImmutable::now();
    $active = Product::factory()->published()->create(['published_at' => $now->subYear()]);
    $idle = Product::factory()->published()->create(['published_at' => $now->subYear()]);
    SpyEngine::reset();
    votesFor($active, 5);

    $first = recompute($now);
    expect($first['reindexed'])->toBe(1)->and(SpyEngine::$indexed)->toHaveKey($active->id)->not->toHaveKey($idle->id);

    // Same instant: nothing changed, nothing written, nothing reindexed.
    SpyEngine::reset();
    $same = recompute($now);
    expect($same['written'])->toBe(0)->and($same['reindexed'])->toBe(0)->and(SpyEngine::$calls)->toBe([]);

    // A few minutes later the decayed score drifts a little: stored, but below the reindex threshold.
    $before = (float) $active->fresh()->trending_score_week;
    $later = recompute($now->addMinutes(10));
    expect($later['written'])->toBe(1)->and($later['reindexed'])->toBe(0)
        ->and((float) $active->fresh()->trending_score_week)->toBeLessThan($before);
});

it('puts the stored scores in the search document', function () {
    $p = Product::factory()->published()->create(['trending_score_week' => 4.5]);

    expect($p->fresh()->toSearchableArray())->toHaveKeys(['trending_score_today', 'trending_score_week', 'trending_score_month', 'trending_score_all'])
        ->and($p->fresh()->toSearchableArray()['trending_score_week'])->toBe(4.5);
});

it('lets Settings override the weights', function () {
    $p = Product::factory()->published()->create(['published_at' => now()->subYear()]);
    votesFor($p, 3);
    recompute();
    $base = $p->fresh()->trending_score_week;

    app(Settings::class)->set('ranking.weights.votes', 10);
    recompute();

    expect($p->fresh()->trending_score_week)->toBeGreaterThan($base * 5);
});

it('orders the directory trending sort and the home feed by the stored score', function () {
    $hot = Product::factory()->published()->create(['published_at' => now()->subDays(3)]);
    $steady = Product::factory()->published()->create(['published_at' => now()->subDays(3), 'votes_count' => 99]);
    votesFor($hot, 6, 1);
    votesFor($steady, 6, 100);
    recompute();

    $ids = collect(ProductDirectoryQuery::paginate([], 'trending')->items())->pluck('id')->all();
    expect($ids)->toBe([$hot->id, $steady->id]);
    expect(collect(HomeFeed::build()['trending']['today'])->pluck('id')->all())->toBe([$hot->id]);
});

it('dispatches RecomputeTrending to the queue every ten minutes', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->description, 'RecomputeTrending'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('*/10 * * * *');

    Queue::fake();
    $this->artisan('ranking:recompute')->assertSuccessful();
    Queue::assertPushed(RecomputeTrending::class);
});

it('lists top rated products only above the review threshold and shows an empty state otherwise', function () {
    $this->get('/products?sort=rated')->assertOk()->assertInertia(fn ($p) => $p->where('products.data', []));

    $few = Product::factory()->published()->create(['reviews_count' => 2, 'rating_avg' => 5, 'weighted_rating' => 4.9]);
    $none = Product::factory()->published()->create();
    expect(ProductDirectoryQuery::paginate([], 'rated')->items())->toBe([]);

    $good = Product::factory()->published()->create(['reviews_count' => 3, 'rating_avg' => 4.5, 'weighted_rating' => 4.1]);
    $better = Product::factory()->published()->create(['reviews_count' => 9, 'rating_avg' => 4.8, 'weighted_rating' => 4.6]);
    expect(collect(ProductDirectoryQuery::paginate([], 'rated')->items())->pluck('id')->all())->toBe([$better->id, $good->id]);

    app(Settings::class)->set('ranking.top_rated.min_reviews', 2);
    HomeFeed::forget();
    expect(collect(HomeFeed::build()['topRated'])->pluck('id')->all())->toContain($few->id)->not->toContain($none->id);
});

it('applies the top rated threshold to search too', function () {
    $few = Product::factory()->published()->create(['name' => 'Rateme few', 'reviews_count' => 1, 'weighted_rating' => 4.9]);
    $ok = Product::factory()->published()->create(['name' => 'Rateme ok', 'reviews_count' => 5, 'weighted_rating' => 4.0]);

    $r = $this->get('/search?q=rateme&sort=rated')->assertOk();

    expect(collect($r->viewData('page')['props']['products']['data'])->pluck('id')->all())->toBe([$ok->id]);
});
