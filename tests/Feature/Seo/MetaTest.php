<?php

use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Models\Product;
use Inertia\Testing\AssertableInertia as Assert;

it('provides title, description, canonical and OpenGraph metadata on product pages', function () {
    $product = Product::factory()->published()->create([
        'name' => 'Orbit AI',
        'slug' => 'orbit-ai',
        'tagline' => 'Fast workflow automation for teams',
    ]);

    $this->get('/products/orbit-ai')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Show')
            ->where('seo.title', 'Orbit AI — Fast workflow automation for teams')
            ->where('seo.description', 'Fast workflow automation for teams')
            ->where('seo.canonical', url('/products/orbit-ai'))
            ->where('seo.noindex', false)
            ->where('seo.og.title', 'Orbit AI — Fast workflow automation for teams')
            ->where('seo.og.description', 'Fast workflow automation for teams')
            ->where('seo.og.url', url('/products/orbit-ai'))
            ->where('seo.og.type', 'website'));
});

it('marks filtered or sorted directory URLs as noindex,follow with canonical to base URL', function () {
    $this->get('/products')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('seo.noindex', false)
            ->where('seo.robots', 'index,follow')
            ->where('seo.canonical', url('/products')));

    $this->get('/products?pricing=free&sort=popular')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('seo.noindex', true)
            ->where('seo.robots', 'noindex,follow')
            ->where('seo.canonical', url('/products')));
});

it('301-redirects a merged product slug to the surviving product', function () {
    $keep = Product::factory()->published()->create(['slug' => 'surviving-tool']);
    $drop = Product::factory()->published()->create(['slug' => 'old-duplicate-tool']);

    app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop);

    $this->get('/products/old-duplicate-tool')
        ->assertStatus(301)
        ->assertRedirect('/products/surviving-tool');
});

it('serves robots.txt with Sitemap directive and renders custom 404 page for missing web routes', function () {
    $res = $this->get('/robots.txt')->assertOk();
    expect($res->headers->get('Content-Type'))->toContain('text/plain')
        ->and($res->getContent())->toContain('Disallow: /admin')
        ->and($res->getContent())->toContain('Sitemap: '.url('/sitemap.xml'));

    $this->get('/definitely-does-not-exist-xyz')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Errors/NotFound'));
});
