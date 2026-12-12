<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductLink;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Catalog\Models\Redirect;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Laravel\Scout\EngineManager;
use Tests\Support\SpyEngine;

beforeEach(function () {
    Cache::flush();
    MergeProducts::flushRegistered();
    SpyEngine::reset();
    app(EngineManager::class)->extend('spy', fn () => new SpyEngine);
    config(['scout.driver' => 'spy']);
});

afterEach(fn () => MergeProducts::flushRegistered());

function mergePair(): array
{
    $keep = Product::factory()->published()->create(['slug' => 'keep-me', 'name' => 'Keep', 'tagline' => null, 'description' => 'Keep desc']);
    $drop = Product::factory()->published()->create(['slug' => 'drop-me', 'name' => 'Drop', 'tagline' => 'Drop tagline', 'description' => 'Drop desc']);

    return [$keep, $drop];
}

it('moves children, unions tags/categories, fills only empty fields, redirects, soft-deletes and de-indexes', function () {
    [$keep, $drop] = mergePair();
    [$c1, $c2] = Category::factory()->count(2)->create();
    [$t1, $t2] = Tag::factory()->count(2)->create();
    $keep->syncCategories([$c1->id]);
    $drop->syncCategories([$c1->id, $c2->id]);
    $keep->syncTags([$t1->id]);
    $drop->syncTags([$t2->id]);
    ProductFeature::factory()->create(['product_id' => $keep->id, 'title' => 'Shared', 'sort_order' => 0]);
    ProductFeature::factory()->create(['product_id' => $drop->id, 'title' => 'shared']);
    ProductFeature::factory()->create(['product_id' => $drop->id, 'title' => 'Unique']);
    ProductLink::factory()->create(['product_id' => $keep->id, 'url' => 'https://a.example.com']);
    ProductLink::factory()->create(['product_id' => $drop->id, 'url' => 'https://a.example.com']);
    ProductLink::factory()->create(['product_id' => $drop->id, 'url' => 'https://b.example.com']);
    ProductImage::factory()->create(['product_id' => $drop->id, 'path' => 'x/1.png']);
    $keep->reindex();
    $drop->reindex();
    $admin = roleUser('admin');

    app(MergeProducts::class)->handle($admin, $keep, $drop);

    $keep->refresh();
    expect($keep->categories->pluck('id')->sort()->values()->all())->toBe([$c1->id, $c2->id])
        ->and($keep->tags->pluck('id')->sort()->values()->all())->toBe([$t1->id, $t2->id])
        ->and($keep->features->pluck('title')->all())->toBe(['Shared', 'Unique'])
        ->and($keep->links->pluck('url')->sort()->values()->all())->toBe(['https://a.example.com', 'https://b.example.com'])
        ->and($keep->images->pluck('path')->all())->toBe(['x/1.png'])
        ->and($keep->description)->toBe('Keep desc')          // non-empty field untouched
        ->and($keep->tagline)->toBe('Drop tagline');          // empty field filled

    $trashed = Product::withTrashed()->find($drop->id);
    expect($trashed->trashed())->toBeTrue()->and($trashed->slug)->toBe('drop-me')
        ->and(SpyEngine::$indexed)->not->toHaveKey($drop->id)->and(SpyEngine::$indexed)->toHaveKey($keep->id);

    $r = Redirect::where('from_path', '/products/drop-me')->sole();
    expect($r->to_path)->toBe('/products/keep-me')->and($r->status_code)->toBe(301);

    $log = AuditLog::where('action', 'product.merged')->sole();
    expect($log->subject_id)->toBe($keep->id)->and($log->actor_id)->toBe($admin->id)
        ->and($log->meta['dropped_id'])->toBe($drop->id)->and($log->meta['dropped_slug'])->toBe('drop-me');
});

it('refuses keep == drop, soft-deleted products, and changes nothing', function () {
    [$keep, $drop] = mergePair();
    $admin = roleUser('admin');

    expect(fn () => app(MergeProducts::class)->handle($admin, $keep, $keep))->toThrow(ValidationException::class);

    $drop->delete();
    expect(fn () => app(MergeProducts::class)->handle($admin, $keep, $drop))->toThrow(ValidationException::class);
    expect(fn () => app(MergeProducts::class)->handle($admin, $drop, $keep->fresh()))->toThrow(ValidationException::class);

    expect(Redirect::count())->toBe(0)->and(AuditLog::count())->toBe(0);
});

it('rolls everything back when a registered relation mover fails', function () {
    [$keep, $drop] = mergePair();
    $t = Tag::factory()->create();
    $drop->syncTags([$t->id]);
    MergeProducts::register('boom', function () {
        throw new RuntimeException('boom');
    });

    expect(fn () => app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop))->toThrow(RuntimeException::class);

    expect($keep->fresh()->tags)->toHaveCount(0)->and(Product::find($drop->id))->not->toBeNull()
        ->and(Redirect::count())->toBe(0)->and(AuditLog::count())->toBe(0);
});

it('runs every relation registered in the registry', function () {
    [$keep, $drop] = mergePair();
    $seen = [];
    MergeProducts::register('votes', function (Product $k, Product $d) use (&$seen) {
        $seen[] = [$k->id, $d->id];
    });

    expect(array_keys(MergeProducts::relations()))->toContain('tags', 'categories', 'features', 'images', 'links', 'votes');

    app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop);

    expect($seen)->toBe([[$keep->id, $drop->id]]);
});

it('merges over HTTP by keep_slug; admin only; validates', function () {
    [$keep, $drop] = mergePair();

    $this->actingAs(roleUser('moderator'))->post("/admin/products/{$drop->id}/merge", ['keep_slug' => 'keep-me'])->assertForbidden();

    $this->actingAs($admin = roleUser('admin'));
    $this->post("/admin/products/{$drop->id}/merge", ['keep_slug' => 'nope'])->assertSessionHasErrors('keep_slug');
    $this->post("/admin/products/{$drop->id}/merge", ['keep_slug' => 'drop-me'])->assertSessionHasErrors('keep_slug');
    $this->post("/admin/products/{$drop->id}/merge", ['keep_slug' => 'keep-me'])->assertRedirect('/admin/products');

    expect(Product::find($drop->id))->toBeNull()->and(Redirect::count())->toBe(1);
});

it('flushes the home feed and the redirect cache on merge', function () {
    [$keep, $drop] = mergePair();
    HomeFeed::build();
    Cache::put(Redirect::cacheKey('/products/drop-me'), 'miss', 300);

    app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop);

    expect(Cache::has(HomeFeed::KEY))->toBeFalse()->and(Cache::has(Redirect::cacheKey('/products/drop-me')))->toBeFalse();
});

it('keeps the drop slug reserved so it cannot be reused', function () {
    [$keep, $drop] = mergePair();
    app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop);

    $this->actingAs(roleUser('admin'))->post('/admin/products', ['name' => 'Reuse', 'slug' => 'drop-me', 'pricing_model' => 'free', 'product_type' => 'saas', 'status' => 'draft'])->assertSessionHasErrors('slug');
});

it('ignores status when choosing what may be merged', function () {
    $keep = Product::factory()->status(ProductStatus::Draft)->create();
    $drop = Product::factory()->status(ProductStatus::Pending)->create();

    app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop);

    expect(Product::find($drop->id))->toBeNull();
});
