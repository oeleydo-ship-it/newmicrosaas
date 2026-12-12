<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Actions\ApproveProduct;
use App\Domain\Catalog\Actions\FeatureProduct;
use App\Domain\Catalog\Actions\RejectProduct;
use App\Domain\Catalog\Actions\SuspendProduct;
use App\Domain\Catalog\Actions\UnfeatureProduct;
use App\Domain\Catalog\Actions\UnsuspendProduct;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Services\HomeFeed;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Scout\EngineManager;
use Tests\Support\SpyEngine;

beforeEach(function () {
    Cache::flush();
    SpyEngine::reset();
    app(EngineManager::class)->extend('spy', fn () => new SpyEngine);
    config(['scout.driver' => 'spy']);
});

function validProductPayload(array $over = []): array
{
    return array_merge([
        'name' => 'Quill Writer',
        'slug' => '',
        'tagline' => 'Write faster',
        'description' => 'A long description.',
        'website_url' => 'https://quill.example.com',
        'pricing_model' => 'freemium',
        'product_type' => 'saas',
        'status' => 'draft',
        'categories' => [],
        'tags' => [],
        'features' => [],
    ], $over);
}

// ------------------------------------------------------------ authorization matrix

/** [verb, uri-builder, moderator allowed?] */
dataset('product-routes', function () {
    return [
        'index' => ['get', fn (Product $p) => '/admin/products', true],
        'approve' => ['post', fn (Product $p) => "/admin/products/{$p->id}/approve", true],
        'reject' => ['post', fn (Product $p) => "/admin/products/{$p->id}/reject", true],
        'suspend' => ['post', fn (Product $p) => "/admin/products/{$p->id}/suspend", true],
        'unsuspend' => ['post', fn (Product $p) => "/admin/products/{$p->id}/unsuspend", true],
        'create form' => ['get', fn (Product $p) => '/admin/products/create', false],
        'store' => ['post', fn (Product $p) => '/admin/products', false],
        'edit form' => ['get', fn (Product $p) => "/admin/products/{$p->id}/edit", false],
        'update' => ['put', fn (Product $p) => "/admin/products/{$p->id}", false],
        'feature' => ['post', fn (Product $p) => "/admin/products/{$p->id}/feature", false],
        'unfeature' => ['delete', fn (Product $p) => "/admin/products/{$p->id}/feature", false],
        'merge' => ['post', fn (Product $p) => "/admin/products/{$p->id}/merge", false],
    ];
});

it('redirects guests to login', function (string $verb, Closure $uri) {
    $p = Product::factory()->published()->create();
    $this->{$verb}($uri($p))->assertRedirect('/login');
})->with('product-routes');

it('forbids plain users and product owners', function (string $verb, Closure $uri, bool $modOk, string $role) {
    $p = Product::factory()->published()->create();
    $this->actingAs(roleUser($role))->{$verb}($uri($p))->assertForbidden();
})->with('product-routes')->with(['user', 'product_owner']);

it('lets moderators reach only the moderation endpoints', function (string $verb, Closure $uri, bool $modOk) {
    $p = Product::factory()->published()->create();
    $res = $this->actingAs(roleUser('moderator'))->{$verb}($uri($p));
    $modOk ? expect($res->status())->not->toBe(403) : $res->assertForbidden();
})->with('product-routes');

it('lets admins and super admins through everything', function (string $verb, Closure $uri, bool $modOk, string $role) {
    $p = Product::factory()->published()->create();
    expect($this->actingAs(roleUser($role))->{$verb}($uri($p))->status())->not->toBe(403);
})->with('product-routes')->with(['admin', 'super_admin']);

// ------------------------------------------------------------ actions + transitions

it('approves a pending product, stamps published_at, audits and flushes the home feed', function () {
    $mod = roleUser('moderator');
    $p = Product::factory()->status(ProductStatus::Pending)->create();
    HomeFeed::build();
    expect(Cache::has(HomeFeed::KEY))->toBeTrue();

    $this->actingAs($mod)->post("/admin/products/{$p->id}/approve")->assertRedirect();

    $p->refresh();
    expect($p->status)->toBe(ProductStatus::Published)->and($p->published_at)->not->toBeNull()
        ->and(Cache::has(HomeFeed::KEY))->toBeFalse()
        ->and(SpyEngine::$indexed)->toHaveKey($p->id);

    $log = AuditLog::where('action', 'product.approved')->sole();
    expect($log->actor_id)->toBe($mod->id)->and($log->subject_id)->toBe($p->id)
        ->and($log->meta['from'])->toBe('pending')->and($log->meta['to'])->toBe('published');
});

it('rejects with a required reason (max 1000) and audits it', function () {
    $mod = roleUser('moderator');
    $p = Product::factory()->status(ProductStatus::Pending)->create();

    $this->actingAs($mod)->post("/admin/products/{$p->id}/reject", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($mod)->post("/admin/products/{$p->id}/reject", ['reason' => str_repeat('x', 1001)])->assertSessionHasErrors('reason');
    expect($p->fresh()->status)->toBe(ProductStatus::Pending);

    $this->actingAs($mod)->post("/admin/products/{$p->id}/reject", ['reason' => 'Spam'])->assertRedirect();

    expect($p->fresh()->status)->toBe(ProductStatus::Rejected)
        ->and(AuditLog::where('action', 'product.rejected')->sole()->meta['reason'])->toBe('Spam');
});

it('suspends a published product, removes it from the index, requires a reason', function () {
    $mod = roleUser('moderator');
    $p = Product::factory()->published()->create();
    $p->reindex();
    expect(SpyEngine::$indexed)->toHaveKey($p->id);

    $this->actingAs($mod)->post("/admin/products/{$p->id}/suspend", [])->assertSessionHasErrors('reason');
    $this->actingAs($mod)->post("/admin/products/{$p->id}/suspend", ['reason' => 'Malware'])->assertRedirect();

    expect($p->fresh()->status)->toBe(ProductStatus::Suspended)
        ->and(SpyEngine::$indexed)->not->toHaveKey($p->id)
        ->and(AuditLog::where('action', 'product.suspended')->sole()->meta['reason'])->toBe('Malware');
});

it('unsuspends back to published and re-indexes', function () {
    $mod = roleUser('moderator');
    $p = Product::factory()->status(ProductStatus::Suspended)->create(['published_at' => now()]);

    $this->actingAs($mod)->post("/admin/products/{$p->id}/unsuspend")->assertRedirect();

    expect($p->fresh()->status)->toBe(ProductStatus::Published)->and(SpyEngine::$indexed)->toHaveKey($p->id)
        ->and(AuditLog::where('action', 'product.unsuspended')->count())->toBe(1);
});

it('refuses invalid transitions with a validation error, not a 500', function (ProductStatus $from, string $uri, array $body) {
    $p = Product::factory()->status($from)->create();

    $this->actingAs(roleUser('admin'))->from('/admin/products')->post("/admin/products/{$p->id}/{$uri}", $body)
        ->assertSessionHasErrors('status')->assertRedirect('/admin/products');

    expect($p->fresh()->status)->toBe($from)->and(AuditLog::count())->toBe(0);
})->with([
    'approve suspended' => [ProductStatus::Suspended, 'approve', []],
    'approve rejected' => [ProductStatus::Rejected, 'approve', []],
    'approve published' => [ProductStatus::Published, 'approve', []],
    'reject published' => [ProductStatus::Published, 'reject', ['reason' => 'x']],
    'reject draft' => [ProductStatus::Draft, 'reject', ['reason' => 'x']],
    'suspend pending' => [ProductStatus::Pending, 'suspend', ['reason' => 'x']],
    'suspend suspended' => [ProductStatus::Suspended, 'suspend', ['reason' => 'x']],
    'unsuspend published' => [ProductStatus::Published, 'unsuspend', []],
]);

it('returns 422 JSON for an invalid transition on a JSON request', function () {
    $p = Product::factory()->status(ProductStatus::Suspended)->create();
    $this->actingAs(roleUser('admin'))->postJson("/admin/products/{$p->id}/approve")->assertStatus(422)->assertJsonValidationErrors('status');
});

it('exposes the documented transition table', function () {
    expect(ApproveProduct::FROM)->toBe([ProductStatus::Draft, ProductStatus::Pending])
        ->and(RejectProduct::FROM)->toBe([ProductStatus::Pending])
        ->and(SuspendProduct::FROM)->toBe([ProductStatus::Published])
        ->and(UnsuspendProduct::FROM)->toBe([ProductStatus::Suspended]);
});

it('features and unfeatures published products only', function () {
    $admin = roleUser('admin');
    $p = Product::factory()->published()->create();
    $draft = Product::factory()->create();

    $this->actingAs($admin)->post("/admin/products/{$p->id}/feature")->assertRedirect();
    expect($p->fresh()->is_featured)->toBeTrue()->and($p->fresh()->featured_at)->not->toBeNull()
        ->and(AuditLog::where('action', 'product.featured')->count())->toBe(1);

    $this->actingAs($admin)->post("/admin/products/{$draft->id}/feature")->assertSessionHasErrors('status');
    expect($draft->fresh()->is_featured)->toBeFalse();

    $this->actingAs($admin)->delete("/admin/products/{$p->id}/feature")->assertRedirect();
    expect($p->fresh()->is_featured)->toBeFalse()->and($p->fresh()->featured_at)->toBeNull()
        ->and(AuditLog::where('action', 'product.unfeatured')->count())->toBe(1);
});

it('writes the audit row in the same transaction as the status change', function () {
    $p = Product::factory()->status(ProductStatus::Pending)->create();
    $actor = roleUser('admin');

    // Make the audit insert fail: the status change must roll back with it.
    DB::statement("ALTER TABLE audit_logs ADD CONSTRAINT audit_fail CHECK (action <> 'product.approved') NOT VALID");
    try {
        expect(fn () => app(ApproveProduct::class)->handle($actor, $p))->toThrow(QueryException::class);
    } finally {
        DB::statement('ALTER TABLE audit_logs DROP CONSTRAINT audit_fail');
    }

    expect($p->fresh()->status)->toBe(ProductStatus::Pending);
});

it('has action classes that never mass-update', function () {
    foreach ([ApproveProduct::class, RejectProduct::class, SuspendProduct::class, UnsuspendProduct::class, FeatureProduct::class, UnfeatureProduct::class] as $c) {
        expect(file_get_contents((new ReflectionClass($c))->getFileName()))->not->toContain('->update(');
    }
});

// ------------------------------------------------------------ create / update / validation

it('creates a published product directly with categories, tags, features and an audit row', function () {
    $admin = roleUser('admin');
    $cat = Category::factory()->create();
    $tag = Tag::factory()->create();

    $this->actingAs($admin)->post('/admin/products', validProductPayload([
        'status' => 'published',
        'categories' => [$cat->id],
        'tags' => [$tag->id],
        'features' => [['title' => 'Grammar', 'description' => 'Fixes it']],
    ]))->assertRedirect();

    $p = Product::where('name', 'Quill Writer')->sole();
    expect($p->slug)->toBe('quill-writer')->and($p->status)->toBe(ProductStatus::Published)
        ->and($p->published_at)->not->toBeNull()
        ->and($p->categories->pluck('id')->all())->toBe([$cat->id])
        ->and($p->tags->pluck('id')->all())->toBe([$tag->id])
        ->and($p->features->pluck('title')->all())->toBe(['Grammar'])
        ->and(SpyEngine::$indexed)->toHaveKey($p->id)
        ->and(AuditLog::where('action', 'product.created')->sole()->subject_id)->toBe($p->id);
});

it('creates a draft that is not indexed', function () {
    $this->actingAs(roleUser('admin'))->post('/admin/products', validProductPayload(['status' => 'draft']))->assertRedirect();
    $p = Product::where('name', 'Quill Writer')->sole();
    expect($p->status)->toBe(ProductStatus::Draft)->and($p->published_at)->toBeNull()->and(SpyEngine::$indexed)->not->toHaveKey($p->id);
});

it('validates product input server-side', function (array $over, string $errorKey) {
    Product::factory()->create(['slug' => 'taken']);
    $this->actingAs(roleUser('admin'))->post('/admin/products', validProductPayload($over))->assertSessionHasErrors($errorKey);
    expect(Product::where('name', 'Quill Writer')->exists())->toBeFalse();
})->with([
    'javascript url' => [['website_url' => 'javascript:alert(1)'], 'website_url'],
    'ftp url' => [['website_url' => 'ftp://x.example.com/a'], 'website_url'],
    'duplicate slug' => [['slug' => 'taken'], 'slug'],
    'bad slug' => [['slug' => 'Bad Slug!'], 'slug'],
    'no name' => [['name' => ''], 'name'],
    'bad pricing' => [['pricing_model' => 'bogus'], 'pricing_model'],
    'bad type' => [['product_type' => 'bogus'], 'product_type'],
    'status not creatable' => [['status' => 'suspended'], 'status'],
    'missing category' => [['categories' => [999999]], 'categories.0'],
    'feature w/o title' => [['features' => [['title' => '']]], 'features.0.title'],
]);

it('updates a product, ignores its own slug for uniqueness, syncs relations, never touches status', function () {
    $admin = roleUser('admin');
    $p = Product::factory()->published()->create(['slug' => 'orig', 'name' => 'Orig']);
    $old = ProductFeature::factory()->create(['product_id' => $p->id, 'title' => 'Old']);
    $cat = Category::factory()->create();

    $this->actingAs($admin)->put("/admin/products/{$p->id}", validProductPayload([
        'name' => 'Renamed', 'slug' => 'orig', 'status' => 'suspended', 'categories' => [$cat->id],
        'features' => [['id' => $old->id, 'title' => 'Kept'], ['title' => 'New']],
    ]))->assertRedirect();

    $p->refresh();
    expect($p->name)->toBe('Renamed')->and($p->status)->toBe(ProductStatus::Published)
        ->and($p->features->pluck('title')->all())->toBe(['Kept', 'New'])
        ->and($p->features->first()->id)->toBe($old->id)
        ->and($p->categories->pluck('id')->all())->toBe([$cat->id])
        ->and(AuditLog::where('action', 'product.updated')->count())->toBe(1);
});

it('rejects a slug owned by another product (including soft-deleted)', function () {
    $other = Product::factory()->create(['slug' => 'gone']);
    $other->delete();
    $p = Product::factory()->create();
    $this->actingAs(roleUser('admin'))->put("/admin/products/{$p->id}", validProductPayload(['slug' => 'gone']))->assertSessionHasErrors('slug');
});

// ------------------------------------------------------------ list

it('lists products with search, status filter and pagination of 25', function () {
    Product::factory()->count(30)->published()->create();
    Product::factory()->create(['name' => 'Zebra Special', 'status' => ProductStatus::Pending]);
    $this->actingAs(roleUser('moderator'));

    $this->get('/admin/products')->assertInertia(fn (Assert $a) => $a->component('Admin/Products/Index')
        ->where('products.per_page', 25)->where('products.total', 31)->has('products.data', 25)->etc());

    $this->get('/admin/products?status=pending')->assertInertia(fn (Assert $a) => $a->where('products.total', 1)->where('products.data.0.name', 'Zebra Special')->etc());
    $this->get('/admin/products?q=zebra')->assertInertia(fn (Assert $a) => $a->where('products.total', 1)->etc());
    $this->get('/admin/products?q=%25')->assertInertia(fn (Assert $a) => $a->where('products.total', 0)->etc());
    $this->get('/admin/products?status=bogus')->assertInertia(fn (Assert $a) => $a->where('products.total', 31)->etc());
});

it('does not run extra queries per row on the list', function () {
    $this->actingAs(roleUser('admin'));
    $count = function (int $n) {
        Product::query()->forceDelete();
        Product::factory()->count($n)->published()->create();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/admin/products')->assertOk();

        return count(DB::getQueryLog());
    };
    $this->get('/admin/products')->assertOk(); // warm-up (first request resolves one-off queries)
    $few = $count(2);
    $many = $count(20);

    expect($many)->toBe($few);
});

it('flags abilities in list props', function () {
    Product::factory()->published()->create();
    $this->actingAs(roleUser('moderator'))->get('/admin/products')->assertInertia(fn (Assert $a) => $a
        ->where('can.create', false)->where('can.merge', false)->where('can.feature', false)->where('can.moderate', true)->etc());
    $this->actingAs(roleUser('admin'))->get('/admin/products')->assertInertia(fn (Assert $a) => $a
        ->where('can.create', true)->where('can.merge', true)->where('can.feature', true)->etc());
});
