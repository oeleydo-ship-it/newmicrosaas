<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

it('keeps SQL query counts bounded (no N+1) on home, directory and product pages', function () {
    $cat = Category::factory()->create();
    $products = Product::factory()->count(15)->published()->create();
    foreach ($products as $p) {
        $p->categories()->attach($cat->id);
    }

    $this->get('/')->assertOk(); // fills the home feed cache, which every later visitor uses
    foreach (['/' => 15, '/products' => 25, '/products/'.$products->first()->slug => 25] as $uri => $limit) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($uri)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($count)->toBeLessThanOrEqual($limit, "Expected <= {$limit} queries on {$uri}, got {$count}");
    }
});

it('builds the home feed with the same number of queries for few and for many products', function () {
    $count = function (): int {
        App\Domain\Catalog\Services\HomeFeed::forget();
        DB::flushQueryLog();
        DB::enableQueryLog();
        App\Domain\Catalog\Services\HomeFeed::build();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $cat = Category::factory()->create();
    $add = fn (int $n) => Product::factory()->count($n)->published()->create()->each(fn ($p) => $p->categories()->attach($cat->id));

    $add(4);
    $few = $count();
    $add(12);
    expect($count())->toBe($few)->and($few)->toBeLessThanOrEqual(30);
});
