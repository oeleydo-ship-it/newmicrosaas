<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Discovery\Jobs\SitemapGenerator;
use App\Domain\Discovery\Services\AlternativeTools;
use App\Domain\Forum\Models\ForumPost;
use App\Domain\Forum\Models\ForumTopic;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Cache::flush());

/** @return list<string> site paths linked from the HTML a crawler without JavaScript receives */
function crawlerLinks(string $html): array
{
    preg_match_all('#<a href="([^"]+)"#', str($html)->after('data-server-fallback')->value(), $m);
    $paths = array_map(fn ($h) => str_replace(url('/'), '', html_entity_decode($h)) ?: '/', $m[1]);

    return array_values(array_unique(array_filter($paths, fn ($p) => str_starts_with($p, '/'))));
}

it('links every sitemap page from another page, starting at the homepage', function () {
    Storage::fake('local');
    $author = User::factory()->create(['email_verified_at' => now()]);
    $category = Category::factory()->create();
    foreach (range(1, 30) as $i) {
        $p = Product::factory()->published()->create(['alternatives_to' => ["Tool {$i}.ai", 'Notion']]);
        if ($i > 5) {
            $p->categories()->attach($category->id);
        }
        BlogPost::query()->create(['title' => "Post {$i}", 'slug' => "post-{$i}", 'content' => '<p>Text</p>', 'status' => 'published', 'published_at' => now()->subHours($i)]);
    }
    foreach (ForumTopic::query()->get() as $t => $topic) {
        foreach (range(1, 6) as $i) {
            ForumPost::query()->create(['topic_id' => $topic->id, 'user_id' => $author->id, 'title' => "Thread {$t} {$i}", 'slug' => "thread-{$t}-{$i}", 'body' => '<p>'.str_repeat('A long enough body. ', 5).'</p>', 'score' => 1]);
        }
    }

    (new SitemapGenerator)->handle();
    preg_match_all('#<loc>([^<]+)</loc>#', (string) Storage::disk('local')->get(SitemapGenerator::DIR.'/sitemap-all.xml'), $m);
    $expected = array_map(fn ($u) => rtrim(str_replace(url('/'), '', html_entity_decode($u)), '/') ?: '/', $m[1]);
    expect(count($expected))->toBeGreaterThan(120);

    // Only the list pages are visited: every other page must be linked from one of them.
    $inbound = [];
    $queue = ['/'];
    $seen = ['/' => true];
    while (($path = array_shift($queue)) !== null) {
        foreach (crawlerLinks((string) $this->get($path)->getContent()) as $link) {
            if ($link !== $path) {
                $inbound[$link] = true;
            }
            $isList = preg_match('#^/(products|alternatives|forum|blog|tools|categories|collections|launches|deals)?(\?page=\d+)?$#', $link) === 1;
            if ($isList && ! isset($seen[$link])) {
                $seen[$link] = true;
                $queue[] = $link;
            }
        }
    }

    expect(array_values(array_diff($expected, array_keys($inbound))))->toBe([]);
});

it('links a new tool page from the hub, the product and related tool pages as soon as the product is published', function () {
    $category = Category::factory()->create();
    Product::factory()->published()->create(['alternatives_to' => ['Jasper']])->categories()->attach($category->id);
    $new = Product::factory()->create(['alternatives_to' => ['Copy.ai']]);
    $new->categories()->attach($category->id);
    expect(crawlerLinks($this->get('/alternatives')->getContent()))->toContain('/alternatives/jasper')->not->toContain('/alternatives/copyai');

    $new->update(['status' => ProductStatus::Published, 'published_at' => now()]);

    foreach (['/alternatives', "/products/{$new->slug}", '/alternatives/jasper'] as $page) {
        expect(crawlerLinks($this->get($page)->assertOk()->getContent()))->toContain('/alternatives/copyai');
    }
    $this->get("/products/{$new->slug}")->assertInertia(fn (Assert $p) => $p->where('product.alternative_links', [['name' => 'Copy.ai', 'slug' => 'copyai']]));
});

it('links a product to its own alternatives page once another product names it', function () {
    Product::factory()->published()->create(['name' => 'Box', 'slug' => 'box']);
    expect(crawlerLinks($this->get('/products/box')->getContent()))->not->toContain('/alternatives/box');

    Product::factory()->published()->create(['alternatives_to' => ['Box']]);
    expect(crawlerLinks($this->get('/products/box')->getContent()))->toContain('/alternatives/box');
});

it('redirects the old hyphenated tool addresses and keeps real ones', function () {
    Product::factory()->published()->create(['alternatives_to' => ['Copy.ai', 'Zoho Invoice', 'ZohoInvoice']]);

    $this->get('/alternatives/copy-ai')->assertStatus(301)->assertRedirect('/alternatives/copyai');
    foreach (['copyai', 'zoho-invoice', 'zohoinvoice'] as $slug) {
        $this->get("/alternatives/{$slug}")->assertOk();
    }
});

it('spreads related links evenly over all tool pages', function () {
    Product::factory()->published()->create(['alternatives_to' => ['A', 'B', 'C', 'D', 'E', 'F']]);

    $linked = collect(range('a', 'f'))->flatMap(fn ($slug) => array_column(AlternativeTools::related($slug, 2), 'slug'))->countBy();

    expect($linked->sortKeys()->all())->toBe(array_fill_keys(range('a', 'f'), 2));
});
