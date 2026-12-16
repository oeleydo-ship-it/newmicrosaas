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

    foreach (['/', '/products', '/products/'.$products->first()->slug] as $uri) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($uri)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($count)->toBeLessThanOrEqual(25, "Expected <= 25 queries on {$uri}, got {$count}");
    }
});
