<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductLink;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Queries\ProductDirectoryQuery;
use App\Domain\Catalog\Services\HomeFeed;
use Database\Seeders\CategorySeeder;
use Database\Seeders\DevCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => HomeFeed::forget());

function pub(array $attrs = [], array $categories = [], array $tags = []): Product
{
    $p = Product::factory()->published()->create($attrs);
    if ($categories) {
        $p->syncCategories(array_map(fn ($c) => $c->id, $categories));
    }
    if ($tags) {
        $p->tags()->sync(array_map(fn ($t) => $t->id, $tags));
    }

    return $p;
}

function ids($paginator): array
{
    return collect($paginator->items())->pluck('id')->sort()->values()->all();
}

it('filters by category and pricing returning the exact set', function () {
    $a = Category::factory()->create();
    $b = Category::factory()->create();
    $hit = pub(['pricing_model' => 'free'], [$a]);
    pub(['pricing_model' => 'paid'], [$a]);
    pub(['pricing_model' => 'free'], [$b]);

    $r = ProductDirectoryQuery::paginate(['category' => $a->slug, 'pricing' => 'free'], 'recent');

    expect(ids($r))->toBe([$hit->id]);
});

it('filters by tag, type, min_rating and escaped search', function () {
    $t = Tag::factory()->create();
    $tagged = pub(['product_type' => 'plugin'], [], [$t]);
    $rated = pub(['name' => '100% Pure_Tool', 'rating_avg' => 4.5, 'reviews_count' => 4]);
    $other = pub(['name' => 'Plain', 'rating_avg' => 2.0]);

    expect(ids(ProductDirectoryQuery::paginate(['tag' => $t->slug], 'recent')))->toBe([$tagged->id]);
    expect(ids(ProductDirectoryQuery::paginate(['type' => 'plugin'], 'recent')))->toBe([$tagged->id]);
    expect(ids(ProductDirectoryQuery::paginate(['min_rating' => '4'], 'recent')))->toBe([$rated->id]);
    expect(ids(ProductDirectoryQuery::paginate(['q' => '100% pure_'], 'recent')))->toBe([$rated->id]);
    // wildcards are literal, not patterns
    expect(ids(ProductDirectoryQuery::paginate(['q' => '%'], 'recent')))->toBe([$rated->id]);
    expect(ids(ProductDirectoryQuery::paginate(['q' => '_____'], 'recent')))->toBe([]);
    expect($other)->not->toBeNull();
});

it('never lists unpublished or deleted products', function () {
    $v = pub();
    foreach ([ProductStatus::Draft, ProductStatus::Pending, ProductStatus::Rejected, ProductStatus::Suspended] as $s) {
        Product::factory()->status($s)->create(['published_at' => now()]);
    }
    pub()->delete();

    expect(ids(ProductDirectoryQuery::paginate([], 'recent')))->toBe([$v->id]);
});

it('ignores unknown filter values and sorts', function () {
    $x = pub();
    $y = pub();

    $r = ProductDirectoryQuery::paginate(['pricing' => 'bogus', 'type' => 'nope', 'min_rating' => '99', 'q' => ['arr']], 'sideways');

    expect(ids($r))->toBe([$x->id, $y->id]);
});

it('orders by each sort', function () {
    $old = pub(['published_at' => now()->subDays(5), 'votes_count' => 50, 'rating_avg' => 3, 'weighted_rating' => 3.1, 'reviews_count' => 5]);
    $new = pub(['published_at' => now(), 'votes_count' => 1, 'rating_avg' => 4, 'weighted_rating' => 4.2, 'reviews_count' => 5]);

    $order = fn (string $s) => collect(ProductDirectoryQuery::paginate([], $s)->items())->pluck('id')->all();

    expect($order('recent'))->toBe([$new->id, $old->id]);
    expect($order('popular'))->toBe([$old->id, $new->id]);
    expect($order('trending'))->toBe([$old->id, $new->id]);
    expect($order('rated'))->toBe([$new->id, $old->id]);
});

it('paginates server-side with a fixed page size', function () {
    Product::factory()->published()->count(30)->create();

    $p1 = ProductDirectoryQuery::paginate([], 'recent');
    expect($p1->perPage())->toBe(24)->and(count($p1->items()))->toBe(24)->and($p1->total())->toBe(30);

    $this->get('/products?per_page=1000')->assertOk()->assertInertia(fn (Assert $p) => $p->has('products.data', 24));
    $page2 = $this->get('/products?page=2')->viewData('page')['props']['products']['data'];
    $page1 = $this->get('/products')->viewData('page')['props']['products']['data'];
    expect(count($page2))->toBe(6);
    expect(array_intersect(array_column($page1, 'id'), array_column($page2, 'id')))->toBe([]);
});

it('returns an empty page, not an error, far past the end or on junk page values', function () {
    Product::factory()->published()->count(3)->create();

    $this->get('/products?page=9999')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Products/Index')->has('products.data', 0));
    $this->get('/products?page=abc')->assertOk();
    $this->get('/products?page=-5')->assertOk();
    $this->get('/products?q[]=x&sort[]=y&category[]=z')->assertOk();
});

it('uses a constant number of queries regardless of page size', function () {
    $c = Category::factory()->create();
    $t = Tag::factory()->create();
    $count = function (int $n) use ($c, $t) {
        Product::query()->forceDelete();
        Product::factory()->published()->count($n)->create()->each(function ($p) use ($c, $t) {
            $p->syncCategories([$c->id]);
            $p->tags()->sync([$t->id]);
        });
        DB::flushQueryLog();
        DB::enableQueryLog();
        $r = ProductDirectoryQuery::paginate([], 'recent');
        $r->items();
        $q = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$q, count($r->items())];
    };

    [$small, $nSmall] = $count(3);
    [$large, $nLarge] = $count(24);

    expect($nSmall)->toBe(3)->and($nLarge)->toBe(24);
    expect($large)->toBe($small)->and($large)->toBeLessThanOrEqual(8);
});

it('marks filtered, sorted or beyond-page-1 directory urls noindex with a canonical', function () {
    Product::factory()->published()->count(30)->create();

    $this->get('/products')->assertInertia(fn (Assert $p) => $p->where('seo.noindex', false)->where('seo.canonical', url('/products')));
    $this->get('/products?pricing=free')->assertInertia(fn (Assert $p) => $p->where('seo.noindex', true)->where('seo.canonical', url('/products')));
    $this->get('/products?sort=popular')->assertInertia(fn (Assert $p) => $p->where('seo.noindex', true));
    $this->get('/products?page=2')->assertInertia(fn (Assert $p) => $p->where('seo.noindex', true));
});

it('lists a category with its products only', function () {
    $c = Category::factory()->create();
    $other = Category::factory()->create();
    $in = pub([], [$c]);
    pub([], [$other]);
    Product::factory()->status(ProductStatus::Draft)->create()->syncCategories([$c->id]);

    $this->get("/categories/{$c->slug}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Categories/Show')
        ->where('category.slug', $c->slug)
        ->has('products.data', 1)
        ->where('products.data.0.id', $in->id));
    // a category filter in the query string cannot override the page's category
    $this->get("/categories/{$c->slug}?category={$other->slug}")->assertInertia(fn (Assert $p) => $p->has('products.data', 1)->where('products.data.0.id', $in->id));
    $this->get('/categories/does-not-exist')->assertNotFound();
});

it('lists categories with published product counts', function () {
    $c = Category::factory()->create();
    pub([], [$c]);
    Product::factory()->status(ProductStatus::Draft)->create()->syncCategories([$c->id]);

    $this->get('/categories')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('Categories/Index')
        ->where('categories.0.products_count', 1));
});

it('renders the detail page with every optional relation empty', function () {
    $p = pub(['website_url' => null, 'tagline' => null, 'description' => null]);

    $this->get("/products/{$p->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Products/Show')
        ->where('product.slug', $p->slug)
        ->where('product.features', [])
        ->where('product.images', [])
        ->where('product.links', [])
        ->where('product.website_url', null)
        ->where('similar', []));
});

it('renders the detail page with related data and safe urls', function () {
    $c = Category::factory()->create();
    $t = Tag::factory()->create();
    $p = pub(['website_url' => 'https://demo.example/'], [$c], [$t]);
    $sim = pub([], [$c]);
    ProductFeature::factory()->create(['product_id' => $p->id]);
    ProductImage::factory()->create(['product_id' => $p->id]);
    ProductLink::factory()->create(['product_id' => $p->id, 'url' => 'javascript:alert(1)', 'type' => 'twitter']);
    ProductLink::factory()->create(['product_id' => $p->id, 'url' => 'https://x.example/me', 'type' => 'twitter']);

    $this->get("/products/{$p->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('product.website_url', 'https://demo.example/')
        ->has('product.features', 1)
        ->has('product.images', 1)
        ->has('product.links', 1)
        ->where('product.links.0.url', 'https://x.example/me')
        ->has('product.categories', 1)
        ->has('product.tags', 1)
        ->has('similar', 1)
        ->where('similar.0.id', $sim->id));
});

it('404s the detail page for every non-published status and unknown slugs', function () {
    foreach ([ProductStatus::Draft, ProductStatus::Pending, ProductStatus::Rejected, ProductStatus::Suspended] as $s) {
        $p = Product::factory()->status($s)->create();
        $this->get("/products/{$p->slug}")->assertNotFound();
    }
    $gone = pub();
    $gone->delete();
    $this->get("/products/{$gone->slug}")->assertNotFound();
    $this->get('/products/nope')->assertNotFound();
});

it('seeds the reference categories idempotently and never sample products outside local', function () {
    $this->seed(CategorySeeder::class);
    $this->seed(CategorySeeder::class);
    $this->seed(DevCatalogSeeder::class); // environment is "testing": must be a no-op

    expect(Category::count())->toBe(count(CategorySeeder::CATEGORIES))->and(Product::count())->toBe(0);
});

it('seeds ~50 sample products in the local environment with mixed statuses', function () {
    app()->detectEnvironment(fn () => 'local');
    $this->seed(DevCatalogSeeder::class);
    $this->seed(DevCatalogSeeder::class);

    expect(Product::count())->toBe(50)
        ->and(Product::where('status', 'published')->count())->toBe(38)
        ->and(Product::where('website_url', 'not like', '%.example')->count())->toBe(0);
});

it('nulls non-http website urls and survives malformed ones on the detail page', function () {
    $js = pub(['website_url' => 'javascript:alert(1)']);
    $bad = pub(['website_url' => 'http://%']);

    $this->get("/products/{$js->slug}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('product.website_url', null));
    $this->get("/products/{$bad->slug}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('product.website_url', null));
});

it('never exposes owner_id or status in directory or detail props', function () {
    $p = pub();
    $card = $this->get('/products')->viewData('page')['props']['products']['data'][0];
    $detail = $this->get("/products/{$p->slug}")->viewData('page')['props'];

    foreach ([$card, $detail['product']] as $arr) {
        expect($arr)->not->toHaveKey('owner_id');
        expect($arr)->not->toHaveKey('status');
    }
});
