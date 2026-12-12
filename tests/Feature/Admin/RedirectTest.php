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
    mkRedirect('/a', '/b');
    mkRedirect('/b', '/c');
    mkRedirect('/c', '/products/final');
    Product::factory()->published()->create(['slug' => 'final']);

    $this->get('/a')->assertRedirect('/products/final');
});

it('gives up on chains longer than 3 hops (stays a 404)', function () {
    mkRedirect('/a', '/b');
    mkRedirect('/b', '/c');
    mkRedirect('/c', '/d');
    mkRedirect('/d', '/e');

    $this->get('/a')->assertNotFound();
});

it('detects loops and serves the 404', function () {
    mkRedirect('/loop-a', '/loop-b');
    mkRedirect('/loop-b', '/loop-a');
    mkRedirect('/self', '/self');

    $this->get('/loop-a')->assertNotFound();
    $this->get('/self')->assertNotFound();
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
