<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Actions\RecalculateProductRating;
use App\Domain\Community\Models\Review;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('omits AggregateRating JSON-LD when reviews_count is 0 and emits real values once reviewed', function () {
    $product = Product::factory()->published()->create(['name' => 'SchemaTool', 'slug' => 'schema-tool']);

    // Zero reviews -> aggregateRating MUST be absent.
    $this->get('/products/schema-tool')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('structured_data.name', 'SchemaTool')
            ->missing('structured_data.aggregateRating'));

    // Add two visible reviews (5 and 3 -> avg 4.0, count 2).
    foreach ([5, 3] as $stars) {
        Review::create([
            'product_id' => $product->id,
            'user_id' => User::factory()->create()->id,
            'rating' => $stars,
            'title' => 'Review',
            'body' => 'Thoughtful product review with plenty of detail.',
        ]);
    }
    app(RecalculateProductRating::class)->handle($product->id);

    $this->get('/products/schema-tool')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('structured_data.aggregateRating.@type', 'AggregateRating')
            ->where('structured_data.aggregateRating.ratingValue', 4)
            ->where('structured_data.aggregateRating.reviewCount', 2));
});
