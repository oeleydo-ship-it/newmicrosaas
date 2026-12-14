<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Search\Services\ProductSearch;
use App\Domain\Search\Services\SearchLogger;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Scout\Builder;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\CollectionEngine;
use Tests\Support\RecordingEngine;
use Tests\Support\SpyEngine;
use Tests\Support\StaleEngine;

beforeEach(function () {
    HomeFeed::forget();
    Cache::flush();
});

function sp(array $attrs = []): Product
{
    return Product::factory()->published()->create($attrs);
}

function resultIds($response): array
{
    return collect($response->viewData('page')['props']['products']['data'])->pluck('id')->sort()->values()->all();
}

function useSpyEngine(): void
{
    SpyEngine::reset();
    app(EngineManager::class)->extend('spy', fn () => new SpyEngine);
    config(['scout.driver' => 'spy']);
}

// ---------------------------------------------------------------- indexing

it('indexes published products only and exposes the documented searchable array', function () {
    $cat = Category::factory()->create(['name' => 'Writing Tools']);
    $tag = Tag::factory()->create(['name' => 'copywriting']);
    $p = sp(['name' => 'Quill', 'tagline' => 'Write faster', 'pricing_model' => 'free', 'product_type' => 'saas', 'votes_count' => 7]);
    $p->syncCategories([$cat->id]);
    $p->syncTags([$tag->id]);
    ProductFeature::factory()->create(['product_id' => $p->id, 'title' => 'Grammar checker']);

    $doc = $p->fresh()->toSearchableArray();

    expect($doc)->toHaveKeys(['id', 'name', 'tagline', 'description', 'categories', 'category_slugs', 'tags', 'tag_slugs', 'features', 'pricing_model', 'product_type', 'rating_avg', 'votes_count', 'published_at'])
        ->and($doc['id'])->toBe($p->id)
        ->and($doc['categories'])->toBe(['Writing Tools'])
        ->and($doc['tags'])->toBe(['copywriting'])
        ->and($doc['features'])->toBe(['Grammar checker'])
        ->and($doc['votes_count'])->toBe(7)
        ->and($doc['published_at'])->toBeInt();

    expect($p->shouldBeSearchable())->toBeTrue();
    foreach ([ProductStatus::Draft, ProductStatus::Pending, ProductStatus::Rejected, ProductStatus::Suspended] as $s) {
        expect(Product::factory()->status($s)->make()->shouldBeSearchable())->toBeFalse();
    }
});

it('removes a product from the index when unpublished, suspended or soft-deleted', function () {
    useSpyEngine();
    $a = sp();
    $b = sp();
    $c = sp();
    expect(array_keys(SpyEngine::$indexed))->toEqualCanonicalizing([$a->id, $b->id, $c->id]);

    $a->update(['status' => ProductStatus::Suspended]);
    $b->update(['status' => ProductStatus::Draft]);
    $c->delete();

    expect(SpyEngine::$indexed)->toBe([]);

    $c->restore();
    expect(array_keys(SpyEngine::$indexed))->toBe([$c->id]);
});

it('never indexes a draft product', function () {
    useSpyEngine();
    Product::factory()->create();
    expect(SpyEngine::$indexed)->toBe([]);
});

it('re-indexes a product when categories, tags or features change', function () {
    useSpyEngine();
    $p = sp();
    $cat = Category::factory()->create();
    $tag = Tag::factory()->create();

    SpyEngine::$calls = [];
    $p->syncCategories([$cat->id]);
    expect(SpyEngine::$calls)->toContain('update:'.$p->id);

    SpyEngine::$calls = [];
    $p->syncTags([$tag->id]);
    expect(SpyEngine::$calls)->toContain('update:'.$p->id);

    SpyEngine::$calls = [];
    $f = ProductFeature::factory()->create(['product_id' => $p->id]);
    expect(SpyEngine::$calls)->toContain('update:'.$p->id);

    SpyEngine::$calls = [];
    $f->delete();
    expect(SpyEngine::$calls)->toContain('update:'.$p->id);

    SpyEngine::$calls = [];
    $cat->update(['name' => 'Renamed']);
    expect(SpyEngine::$calls)->toContain('update:'.$p->id);
});

it('does not index a non-published product when its relations change', function () {
    useSpyEngine();
    $p = Product::factory()->create();
    $p->syncCategories([Category::factory()->create()->id]);
    expect(SpyEngine::$indexed)->toBe([]);
});

it('declares meilisearch index settings in config', function () {
    $s = config('scout.meilisearch.index-settings')[Product::class] ?? null;

    expect($s)->toBeArray()
        ->and($s['searchableAttributes'][0])->toBe('name')
        ->and($s['filterableAttributes'])->toEqualCanonicalizing(['status', 'category_slugs', 'tag_slugs', 'pricing_model', 'product_type', 'rating_avg', 'reviews_count'])
        ->and($s['sortableAttributes'])->toEqualCanonicalizing(['votes_count', 'rating_avg', 'weighted_rating', 'published_at', 'trending_score_today', 'trending_score_week', 'trending_score_month', 'trending_score_all'])
        ->and($s['typoTolerance']['enabled'])->toBeTrue();
});

// ---------------------------------------------------------------- search

it('finds published products across name, tagline, category, tag and feature', function () {
    $byName = sp(['name' => 'Zebrafish Studio', 'tagline' => 'Unrelated']);
    $byTagline = sp(['name' => 'Alpha', 'tagline' => 'Powered by zebrafish magic']);
    $byCat = sp(['name' => 'Beta']);
    $byCat->syncCategories([Category::factory()->create(['name' => 'Zebrafish Analytics'])->id]);
    $byTag = sp(['name' => 'Gamma']);
    $byTag->syncTags([Tag::factory()->create(['name' => 'zebrafish'])->id]);
    $byFeature = sp(['name' => 'Delta']);
    ProductFeature::factory()->create(['product_id' => $byFeature->id, 'title' => 'Zebrafish exporter']);
    sp(['name' => 'Nope', 'tagline' => 'nothing here']);
    Product::factory()->status(ProductStatus::Suspended)->create(['name' => 'Zebrafish hidden', 'published_at' => now()]);
    sp(['name' => 'Zebrafish trashed'])->delete();

    $r = $this->get('/search?q=zebrafish')->assertOk();

    expect(resultIds($r))->toBe(collect([$byName, $byTagline, $byCat, $byTag, $byFeature])->pluck('id')->sort()->values()->all());
    $r->assertInertia(fn (Assert $p) => $p->component('Search')->where('filters.q', 'zebrafish')->where('products.total', 5));
});

it('applies category, pricing, type and min_rating filters', function () {
    $c1 = Category::factory()->create();
    $c2 = Category::factory()->create();
    $hit = sp(['name' => 'Foo hit', 'pricing_model' => 'free', 'product_type' => 'saas', 'rating_avg' => 4.5]);
    $hit->syncCategories([$c1->id]);
    $other = sp(['name' => 'Foo cat', 'pricing_model' => 'free', 'product_type' => 'saas', 'rating_avg' => 4.5]);
    $other->syncCategories([$c2->id]);
    sp(['name' => 'Foo paid', 'pricing_model' => 'paid', 'product_type' => 'saas', 'rating_avg' => 4.5])->syncCategories([$c1->id]);
    sp(['name' => 'Foo type', 'pricing_model' => 'free', 'product_type' => 'plugin', 'rating_avg' => 4.5])->syncCategories([$c1->id]);
    sp(['name' => 'Foo low', 'pricing_model' => 'free', 'product_type' => 'saas', 'rating_avg' => 2])->syncCategories([$c1->id]);

    $r = $this->get('/search?'.http_build_query(['q' => 'foo', 'category' => $c1->slug, 'pricing' => 'free', 'type' => 'saas', 'min_rating' => 4]))->assertOk();

    expect(resultIds($r))->toBe([$hit->id]);
});

it('treats an unknown category slug as an empty result, not an error', function () {
    sp(['name' => 'Foo']);
    $r = $this->get('/search?q=foo&category=does-not-exist')->assertOk();
    expect(resultIds($r))->toBe([]);
});

it('sorts by votes and recency', function () {
    $low = sp(['name' => 'Sortme low', 'votes_count' => 1, 'published_at' => now()->subDay()]);
    $high = sp(['name' => 'Sortme high', 'votes_count' => 50, 'published_at' => now()->subDays(5)]);
    $new = sp(['name' => 'Sortme new', 'votes_count' => 2, 'published_at' => now()]);

    $order = fn (string $sort) => collect($this->get('/search?q=sortme&sort='.$sort)->viewData('page')['props']['products']['data'])->pluck('id')->all();

    expect($order('popular'))->toBe([$high->id, $new->id, $low->id])
        ->and($order('recent'))->toBe([$new->id, $low->id, $high->id]);
});

it('paginates 24 per page and caps the page number', function () {
    Product::factory()->published()->count(26)->create(['name' => 'Bulk item']);

    $p1 = $this->get('/search?q=bulk')->viewData('page')['props']['products'];
    $p2 = $this->get('/search?q=bulk&page=2')->viewData('page')['props']['products'];
    $far = $this->get('/search?q=bulk&page=999999')->assertOk()->viewData('page')['props']['products'];

    expect($p1['data'])->toHaveCount(24)->and($p2['data'])->toHaveCount(2)->and($far['current_page'])->toBe(50)->and($far['data'])->toBe([]);
    $this->get('/search?q=bulk&page=abc')->assertOk();
    $this->get('/search?q=bulk&page[]=1')->assertOk();
});

it('truncates a query longer than 100 characters', function () {
    $r = $this->get('/search?q='.str_repeat('a', 500))->assertOk();
    expect(mb_strlen($r->viewData('page')['props']['filters']->q))->toBe(100);
});

it('returns highlight ranges as data, never html', function () {
    sp(['name' => 'Acme Writer', 'tagline' => 'The <b>writer</b> tool']);

    $item = $this->get('/search?q=writer')->viewData('page')['props']['products']['data'][0];

    expect($item['highlight']['name'])->toBe([[5, 11]])
        ->and($item['name'])->toBe('Acme Writer')
        ->and($item['highlight']['tagline'])->toBe([[7, 13]]);
});

it('shows popular and recent searches in the no-query state without listing products', function () {
    sp(['name' => 'Anything']);
    $r = $this->get('/search')->assertOk();
    $r->assertInertia(fn (Assert $p) => $p->component('Search')->where('products.total', 0)->has('popular')->where('recent', []));
});

// ---------------------------------------------------------------- malicious input

it('does not let hostile input alter filters or crash', function () {
    $c = Category::factory()->create();
    $p = sp(['name' => 'Safe thing', 'pricing_model' => 'free']);
    $p->syncCategories([$c->id]);

    $hostile = [
        ['q' => '" OR 1=1 --'],
        ['q' => "'; DROP TABLE products; --"],
        ['q' => '[]{}()\\"'],
        ['q' => 'safe', 'category' => '" OR category_slugs EXISTS OR "'],
        ['q' => 'safe', 'category' => $c->slug.'" OR pricing_model = "paid'],
        ['q' => 'safe', 'category' => ['a', 'b']],
        ['q' => 'safe', 'pricing' => 'free" OR pricing_model != "x'],
        ['q' => 'safe', 'min_rating' => '1 OR 1=1'],
        ['q' => 'safe', 'sort' => 'votes_count:desc; DROP'],
        ['q' => ['x']],
    ];
    foreach ($hostile as $params) {
        $r = $this->get('/search?'.http_build_query($params))->assertOk();
        expect((array) $r->viewData('page')['props']['filters'])->not->toHaveKey('category_slugs');
    }

    // The injected category string is not a known slug, so it must produce NO results, not widen the filter.
    $r = $this->get('/search?'.http_build_query(['q' => 'safe', 'category' => $c->slug.'" OR pricing_model = "paid']));
    expect(resultIds($r))->toBe([]);
    // Unknown pricing is dropped (documented behaviour), the exact category still works.
    expect(resultIds($this->get('/search?'.http_build_query(['q' => 'safe', 'category' => $c->slug]))))->toBe([$p->id]);
});

it('builds engine filter strings only from whitelisted values', function () {
    $svc = app(ProductSearch::class);
    $c = Category::factory()->create();

    $resolved = $svc->resolveFilters(['q' => 'x', 'category' => $c->slug.'" OR a = "b', 'pricing' => 'free', 'min_rating' => 4]);
    expect($resolved)->toBeNull();

    $ok = $svc->resolveFilters(['category' => $c->slug, 'pricing' => 'free', 'type' => 'saas', 'min_rating' => 4]);
    expect($ok)->toBe(['category' => $c->slug, 'pricing' => 'free', 'type' => 'saas', 'min_rating' => 4]);
});

// ---------------------------------------------------------------- suggest

it('suggests at most 8 published products', function () {
    Product::factory()->published()->count(12)->create(['name' => 'Suggestible tool']);
    Product::factory()->status(ProductStatus::Suspended)->create(['name' => 'Suggestible hidden']);

    $r = $this->getJson('/search/suggest?q=suggestible')->assertOk();

    expect($r->json('suggestions'))->toHaveCount(8)
        ->and($r->json('suggestions.0'))->toHaveKeys(['name', 'slug', 'tagline', 'category', 'highlight']);
});

it('returns no suggestions for queries shorter than 2 characters', function () {
    sp(['name' => 'Abc']);
    $this->getJson('/search/suggest?q=a')->assertOk()->assertExactJson(['suggestions' => []]);
    $this->getJson('/search/suggest?q=%20a%20')->assertOk()->assertExactJson(['suggestions' => []]);
    $this->getJson('/search/suggest')->assertOk()->assertExactJson(['suggestions' => []]);
});

it('trims and length-limits the suggest query and survives hostile input', function () {
    sp(['name' => 'Trimmed']);
    expect($this->getJson('/search/suggest?q='.urlencode('   trimmed  '))->json('suggestions'))->toHaveCount(1);
    $this->getJson('/search/suggest?q='.str_repeat('z', 5000))->assertOk();
    $this->getJson('/search/suggest?q[]=x')->assertOk()->assertExactJson(['suggestions' => []]);
    $this->getJson('/search/suggest?q='.urlencode('" OR 1=1 ["'))->assertOk();
});

// ---------------------------------------------------------------- fallback

it('falls back to the database query when the engine is unreachable', function () {
    sp(['name' => 'Fallbackable tool']);
    config(['scout.driver' => 'meilisearch', 'scout.meilisearch.host' => 'http://127.0.0.1:9', 'scout.meilisearch.key' => 'x']);
    Log::spy();

    $r = $this->get('/search?q=fallbackable')->assertOk();

    expect(collect($r->viewData('page')['props']['products']['data'])->pluck('name')->all())->toBe(['Fallbackable tool'])
        ->and($r->viewData('page')['props']['degraded'])->toBeTrue();
    Log::shouldHaveReceived('error')->atLeast()->once();

    $this->getJson('/search/suggest?q=fallbackable')->assertOk()->assertExactJson(['suggestions' => []]);
});

// ---------------------------------------------------------------- logging / recent / popular

it('logs searches of 2+ chars without storing an ip, and not for suggest or 1-char queries', function () {
    sp(['name' => 'Logged']);

    $this->get('/search?q=Logged%20%20Thing')->assertOk();
    $this->get('/search?q=a')->assertOk();
    $this->getJson('/search/suggest?q=logged')->assertOk();

    expect(DB::table('search_logs')->count())->toBe(1);
    $row = DB::table('search_logs')->first();
    expect($row->query_normalized)->toBe('logged thing')->and($row->user_id)->toBeNull()->and($row->results_count)->toBe(0);
    $cols = Schema::getColumnListing('search_logs');
    expect($cols)->toEqualCanonicalizing(['id', 'user_id', 'query_normalized', 'results_count', 'created_at']);
});

it('does not log paginated requests twice', function () {
    Product::factory()->published()->count(30)->create(['name' => 'Paged thing']);
    $this->get('/search?q=paged')->assertOk();
    $this->get('/search?q=paged&page=2')->assertOk();
    expect(DB::table('search_logs')->count())->toBe(1);
});

it('keeps recent searches only for the logged-in user, distinct, latest 8', function () {
    $u = User::factory()->create();
    $other = User::factory()->create();

    foreach (['one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'one'] as $i => $term) {
        $this->actingAs($u)->get('/search?q='.$term);
        $this->travel(1)->seconds();
    }
    $this->actingAs($other)->get('/search?q=othersecret');
    auth()->logout();
    $this->app['auth']->forgetGuards();
    $this->get('/search?q=anonymous');

    $r = $this->actingAs($u)->getJson('/search/recent')->assertOk();
    expect($r->json('recent'))->toBe(['one', 'nine', 'eight', 'seven', 'six', 'five', 'four', 'three']);

    $this->actingAs($other)->getJson('/search/recent')->assertOk()->assertJson(['recent' => ['othersecret']]);
    $this->actingAs($u)->get('/search')->assertInertia(fn (Assert $p) => $p->where('recent.0', 'one'));
});

it('rejects recent searches for guests', function () {
    $this->getJson('/search/recent')->assertUnauthorized();
    $this->deleteJson('/search/recent')->assertUnauthorized();
    $this->get('/search')->assertInertia(fn (Assert $p) => $p->where('recent', []));
});

it('lets a user clear only their own recent searches', function () {
    $u = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($u)->get('/search?q=mine');
    $this->actingAs($other)->get('/search?q=theirs');

    $this->actingAs($u)->delete('/search/recent')->assertRedirect();

    expect(SearchLogger::recent($u->id))->toBe([])->and(SearchLogger::recent($other->id))->toBe(['theirs']);
});

it('derives popular searches from the last 30 days with results, only when there are 5+ distinct terms', function () {
    $mk = fn (string $q, int $results, $at = null) => DB::table('search_logs')->insert(['query_normalized' => $q, 'results_count' => $results, 'created_at' => $at ?? now()]);

    foreach (['alpha', 'beta', 'gamma', 'delta'] as $q) {
        $mk($q, 3);
    }
    $mk('noresults', 0);
    $mk('stale', 5, now()->subDays(40));
    expect(SearchLogger::popular())->toBe([]);
    $this->get('/')->assertInertia(fn (Assert $p) => $p->where('popularSearches', ['AI writing', 'Project management', 'Design tools', 'Analytics', 'Developer tools']));

    Cache::flush();
    $mk('epsilon', 2);
    $mk('alpha', 1);
    $popular = SearchLogger::popular();
    expect($popular[0])->toBe('alpha')->and($popular)->toHaveCount(5)->and($popular)->not->toContain('noresults', 'stale');
    $this->get('/')->assertInertia(fn (Assert $p) => $p->where('popularSearches.0', 'alpha'));
});

// ---------------------------------------------------------------- throttling

it('throttles the search endpoints', function () {
    for ($i = 0; $i < 30; $i++) {
        $this->get('/search')->assertOk();
    }
    $this->get('/search')->assertStatus(429);

    for ($i = 0; $i < 60; $i++) {
        $this->getJson('/search/suggest?q=zz')->assertOk();
    }
    $this->getJson('/search/suggest?q=zz')->assertStatus(429);
});

// ---------------------------------------------------------------- defence in depth / failure handling

it('never returns stale index hits for suspended or soft-deleted products', function () {
    $live = sp(['name' => 'Stale live']);
    $suspended = sp(['name' => 'Stale suspended']);
    $trashed = sp(['name' => 'Stale trashed']);
    $suspended->update(['status' => ProductStatus::Suspended]);
    $trashed->delete();
    app(EngineManager::class)->extend('stale', fn () => new StaleEngine);
    config(['scout.driver' => 'stale']);

    $r = $this->get('/search?q=stale')->assertOk();
    expect(resultIds($r))->toBe([$live->id])
        ->and($r->viewData('page')['props']['products']['total'])->toBe(1);

    $names = collect($this->getJson('/search/suggest?q=stale')->json('suggestions'))->pluck('name')->all();
    expect($names)->toBe(['Stale live']);
});

it('re-indexes affected published products when a category or tag is deleted', function () {
    useSpyEngine();
    $p = sp();
    $cat = Category::factory()->create();
    $tag = Tag::factory()->create();
    $p->syncCategories([$cat->id]);
    $p->syncTags([$tag->id]);

    SpyEngine::$calls = [];
    $cat->delete();
    expect(SpyEngine::$calls)->toContain('update:'.$p->id);

    SpyEngine::$calls = [];
    $tag->delete();
    expect(SpyEngine::$calls)->toContain('update:'.$p->id);
    expect($p->fresh()->toSearchableArray()['category_slugs'])->toBe([]);
});

it('does not swallow programming errors as an engine outage', function () {
    sp(['name' => 'Boom']);
    app(EngineManager::class)->extend('boom', fn () => new class extends CollectionEngine
    {
        public function paginate(Builder $builder, $perPage, $page)
        {
            throw new LogicException('bug');
        }

        public function search(Builder $builder)
        {
            throw new TypeError('bug');
        }
    });
    config(['scout.driver' => 'boom']);

    $this->withoutExceptionHandling();
    expect(fn () => $this->get('/search?q=boom'))->toThrow(LogicException::class);
    expect(fn () => $this->getJson('/search/suggest?q=boom'))->toThrow(TypeError::class);
});

it('sends status = published to the engine for both search and suggest', function () {
    RecordingEngine::$wheres = [];
    app(EngineManager::class)->extend('recording', fn () => new RecordingEngine);
    config(['scout.driver' => 'recording']);

    $this->get('/search?q=anything&pricing=free')->assertOk();
    $this->getJson('/search/suggest?q=anything')->assertOk();

    expect(RecordingEngine::$wheres)->toHaveCount(2);
    foreach (RecordingEngine::$wheres as $wheres) {
        expect(collect($wheres)->contains(fn ($w) => $w['field'] === 'status' && $w['operator'] === '=' && $w['value'] === 'published'))->toBeTrue();
    }
});
