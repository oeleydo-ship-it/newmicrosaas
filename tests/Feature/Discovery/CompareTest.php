<?php

use App\Domain\Catalog\Models\Product;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects non-canonical compare order to canonical alphabetical URL with 301', function () {
    $alpha = Product::factory()->published()->create(['slug' => 'alpha-ai', 'name' => 'Alpha AI']);
    $zebra = Product::factory()->published()->create(['slug' => 'zebra-ai', 'name' => 'Zebra AI']);

    $this->get("/compare/{$zebra->slug}-vs-{$alpha->slug}")
        ->assertStatus(301)
        ->assertRedirect("/compare/{$alpha->slug}-vs-{$zebra->slug}");
});

it('renders side-by-side comparison and shows Unknown when pricing is missing', function () {
    $a = Product::factory()->published()->create(['slug' => 'alpha-ai', 'name' => 'Alpha AI', 'pricing_model' => 'unknown']);
    $b = Product::factory()->published()->create(['slug' => 'beta-ai', 'name' => 'Beta AI', 'pricing_model' => 'freemium']);

    $this->get("/compare/{$a->slug}-vs-{$b->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Compare/Show')
            ->has('products', 2)
            ->where('products.0.pricing_model', 'Unknown')
            ->where('products.1.pricing_model', 'freemium')
            ->where('seo.canonical', url("/compare/{$a->slug}-vs-{$b->slug}")));
});

it('allows up to 4 products and rejects a 5th product with 422', function () {
    $slugs = ['a-tool', 'b-tool', 'c-tool', 'd-tool', 'e-tool'];
    foreach ($slugs as $slug) {
        Product::factory()->published()->create(['slug' => $slug]);
    }

    $this->get('/compare/'.implode('-vs-', array_slice($slugs, 0, 4)))->assertOk();
    $this->get('/compare/'.implode('-vs-', $slugs))->assertStatus(422);
});

it('returns 404 when a compared product does not exist or is unpublished', function () {
    $live = Product::factory()->published()->create(['slug' => 'live-ai']);
    $draft = Product::factory()->create(['slug' => 'draft-ai']);

    $this->get("/compare/{$draft->slug}-vs-{$live->slug}")->assertNotFound();
    $this->get("/compare/{$live->slug}-vs-nonexistent-ai")->assertNotFound();
});
