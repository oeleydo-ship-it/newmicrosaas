<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Redirect;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => Cache::flush());

function mkRedirect(string $from, string $to, int $code = 301): void
{
    DB::table('redirects')->insert(['from_path' => $from, 'to_path' => $to, 'status_code' => $code, 'created_at' => now()]);
}

it('redirects a 404 GET to the stored target', function () {
    $keep = Product::factory()->published()->create(['slug' => 'keep']);
    mkRedirect('/products/old-slug', '/products/keep');

    $this->get('/products/old-slug')->assertStatus(301)->assertRedirect('/products/keep');
    $this->get('/products/keep')->assertOk();
});

it('preserves the query string', function () {
    mkRedirect('/products/old', '/products/new');
    $this->get('/products/old?ref=x')->assertRedirect('/products/new?ref=x');
});

it('leaves unmatched 404s alone and caches the miss', function () {
    $this->get('/products/nothing-here')->assertNotFound();
    expect(Cache::get(Redirect::cacheKey('/products/nothing-here')))->toBe('miss');
});

it('only applies to GET requests', function () {
    mkRedirect('/products/old', '/products/new');
    $this->post('/products/old')->assertStatus(405);
});

it('does not consult the database for successful responses', function () {
    Product::factory()->published()->create(['slug' => 'fine']);
    DB::enableQueryLog();
    $this->get('/products/fine')->assertOk();
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'redirects')))->toHaveCount(0);
});

it('follows chains up to 3 hops', function () {
    mkRedirect('/products/a', '/products/b');
    mkRedirect('/products/b', '/products/c');
    mkRedirect('/products/c', '/products/final');
    Product::factory()->published()->create(['slug' => 'final']);

    $this->get('/products/a')->assertRedirect('/products/final');
});

it('gives up on chains longer than 3 hops (stays a 404)', function () {
    mkRedirect('/products/a', '/products/b');
    mkRedirect('/products/b', '/products/c');
    mkRedirect('/products/c', '/products/d');
    mkRedirect('/products/d', '/products/e');

    $this->get('/products/a')->assertNotFound();
});

it('detects loops and serves the 404', function () {
    mkRedirect('/products/loop-a', '/products/loop-b');
    mkRedirect('/products/loop-b', '/products/loop-a');
    mkRedirect('/products/self', '/products/self');

    $this->get('/products/loop-a')->assertNotFound();
    $this->get('/products/self')->assertNotFound();
});

it('refuses off-site and protocol-relative targets', function (string $to) {
    mkRedirect('/products/evil', $to);
    $this->get('/products/evil')->assertNotFound();
})->with(['https://evil.example.com', '//evil.example.com', '/\\evil.example.com', 'javascript:alert(1)', "/ok\r\nLocation: https://evil.example.com", 'evil']);

it('refuses to store an off-site target through the model', function (string $to) {
    expect(fn () => Redirect::record('/products/x', $to))->toThrow(InvalidArgumentException::class);
})->with(['https://evil.example.com', '//evil.example.com', '/\\x']);

it('stores and finds local redirects through Redirect::record and invalidates the cache', function () {
    Cache::put(Redirect::cacheKey('/products/x'), 'miss', 300);
    Redirect::record('/products/x', '/products/y');
    expect(Cache::has(Redirect::cacheKey('/products/x')))->toBeFalse();

    $this->get('/products/x')->assertRedirect('/products/y');
});

it('only honours 301 and 302', function () {
    mkRedirect('/products/odd', '/products/y', 307);
    expect(Redirect::resolve('/products/odd'))->toBe(['to' => '/products/y', 'status' => 301]);
});

it('does zero redirect queries and no cache writes for unrelated 404s', function () {
    DB::enableQueryLog();
    $this->get('/totally/unrelated/path')->assertNotFound();
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'redirects')))->toHaveCount(0)
        ->and(Cache::has(Redirect::cacheKey('/totally/unrelated/path')))->toBeFalse();
});

it('skips over-long paths even under a configured prefix', function () {
    $path = '/products/'.str_repeat('x', 300);
    DB::enableQueryLog();
    $this->get($path)->assertNotFound();
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'redirects')))->toHaveCount(0);
});

it('looks up configured prefixes and caps the negative cache at 60 seconds', function () {
    mkRedirect('/categories/old-cat', '/categories/new-cat');
    $this->get('/categories/old-cat')->assertRedirect('/categories/new-cat');

    $this->get('/products/never-existed')->assertNotFound();
    expect(Cache::get(Redirect::cacheKey('/products/never-existed')))->toBe('miss')
        ->and(config('redirects.miss_ttl'))->toBeLessThanOrEqual(60);
});

it('flattens: repointing existing redirects to the new target, no self loops', function () {
    mkRedirect('/products/a', '/products/old');
    mkRedirect('/products/b', '/products/new');
    Redirect::point('/products/old', '/products/new');
    expect(Redirect::where('from_path', '/products/a')->value('to_path'))->toBe('/products/new')
        ->and(Redirect::where('from_path', '/products/old')->value('to_path'))->toBe('/products/new');

    // pointing back at a path that already redirects to it removes the would-be loop
    Redirect::point('/products/new', '/products/a');
    expect(Redirect::where('from_path', '/products/a')->exists())->toBeFalse()
        ->and(Redirect::where('from_path', '/products/new')->value('to_path'))->toBe('/products/a')
        ->and(Redirect::point('/products/z', '/products/z'))->toBeNull()
        ->and(Redirect::where('from_path', '/products/z')->exists())->toBeFalse();
});
