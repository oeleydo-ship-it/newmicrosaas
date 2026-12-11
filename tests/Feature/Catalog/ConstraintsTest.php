<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Admin\Models\PlatformSetting;
use App\Domain\Admin\Services\Settings;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

it('rejects duplicate product slugs', function () {
    Product::factory()->create(['slug' => 'dup']);
    Product::factory()->create(['slug' => 'dup']);
})->throws(UniqueConstraintViolationException::class);

it('rejects duplicate category slugs', function () {
    Category::factory()->create(['slug' => 'dup']);
    Category::factory()->create(['slug' => 'dup']);
})->throws(UniqueConstraintViolationException::class);

it('rejects duplicate tag slugs', function () {
    Tag::factory()->create(['slug' => 'dup']);
    Tag::factory()->create(['slug' => 'dup']);
})->throws(UniqueConstraintViolationException::class);

it('keeps the slug of a soft-deleted product reserved', function () {
    Product::factory()->create(['slug' => 'gone'])->delete();

    expect(fn () => Product::factory()->create(['slug' => 'gone']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('generates unique slugs automatically, including against soft-deleted rows', function () {
    $first = Product::factory()->create(['name' => 'Acme AI', 'slug' => null]);
    $first->delete();
    $second = Product::factory()->create(['name' => 'Acme AI', 'slug' => null]);
    $third = Category::factory()->create(['name' => 'Writing', 'slug' => null]);
    $fourth = Category::factory()->create(['name' => 'Writing', 'slug' => null]);

    expect($first->slug)->toBe('acme-ai')
        ->and($second->slug)->toBe('acme-ai-2')
        ->and($third->slug)->toBe('writing')
        ->and($fourth->slug)->toBe('writing-2');
});

it('soft deletes products', function () {
    $product = Product::factory()->create();
    $product->delete();

    expect(Product::count())->toBe(0)->and(Product::withTrashed()->count())->toBe(1);
});

it('defines the product status enum', function () {
    expect(collect(ProductStatus::cases())->map->value->all())
        ->toBe(['draft', 'pending', 'published', 'rejected', 'suspended']);
    expect(Product::factory()->create()->status)->toBe(ProductStatus::Draft);
    expect(Product::factory()->published()->create()->status)->toBe(ProductStatus::Published);
});

it('relates products to categories, tags, features, images and links', function () {
    $product = Product::factory()->hasFeatures(2)->hasImages(1)->hasLinks(1)->create();
    $product->categories()->attach(Category::factory()->create());
    $product->tags()->attach(Tag::factory()->count(2)->create());

    $product->refresh();
    expect($product->categories)->toHaveCount(1)
        ->and($product->tags)->toHaveCount(2)
        ->and($product->features)->toHaveCount(2)
        ->and($product->images)->toHaveCount(1)
        ->and($product->links)->toHaveCount(1);
});

it('cascades child rows when a product is hard deleted', function () {
    $product = Product::factory()->hasFeatures(1)->create();
    $product->forceDelete();

    expect(DB::table('product_features')->count())->toBe(0);
});

it('stores secret settings encrypted and returns them via get()', function () {
    $settings = app(Settings::class);
    $settings->set('stripe_secret', 'sk_live_supersecret', secret: true);

    expect($settings->get('stripe_secret'))->toBe('sk_live_supersecret')
        ->and(PlatformSetting::where('key', 'stripe_secret')->value('value'))->not->toContain('sk_live_supersecret')
        ->and(DB::table('platform_settings')->where('key', 'stripe_secret')->value('value'))->not->toContain('sk_live_supersecret');
});

it('returns defaults for unknown settings and never exposes non-public ones via public()', function () {
    $settings = app(Settings::class);
    $settings->set('internal_note', 'hidden');
    $settings->set('site_name', 'AI Directory', public: true);

    expect($settings->get('missing', 'dflt'))->toBe('dflt')
        ->and($settings->public('site_name'))->toBe('AI Directory')
        ->and($settings->public('internal_note'))->toBeNull()
        ->and($settings->allPublic())->toBe(['site_name' => 'AI Directory']);
});

it('refuses to make a secret setting public', function () {
    app(Settings::class)->set('k', 'v', secret: true, public: true);
})->throws(InvalidArgumentException::class);

it('never shares a secret setting through Inertia shared props', function () {
    $settings = app(Settings::class);
    $settings->set('stripe_secret', 'sk_live_supersecret', secret: true);
    $settings->set('internal_note', 'private-note');
    $settings->set('site_name', 'AI Directory', public: true);

    $response = $this->get('/');

    $response->assertInertia(fn ($page) => $page
        ->where('settings.site_name', 'AI Directory')
        ->missing('settings.stripe_secret')
        ->missing('settings.internal_note'));
    expect($response->getContent())->not->toContain('sk_live_supersecret')->not->toContain('private-note');
});

it('records audit log entries', function () {
    $actor = User::factory()->create();
    $product = Product::factory()->create();

    $log = AuditLog::record($actor, 'product.approved', $product, ['reason' => 'ok']);

    expect($log->actor_id)->toBe($actor->id)
        ->and($log->subject->is($product))->toBeTrue()
        ->and($log->meta)->toBe(['reason' => 'ok'])
        ->and($log->action)->toBe('product.approved');
});
