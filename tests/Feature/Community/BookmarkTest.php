<?php

use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function bookmarkable(array $over = []): Product
{
    return Product::factory()->published()->create($over);
}

it('guests cannot bookmark', function () {
    $p = bookmarkable();
    $this->postJson("/products/{$p->slug}/bookmark")->assertUnauthorized();
    expect(DB::table('bookmarks')->count())->toBe(0);
});

it('adds and removes a bookmark idempotently', function () {
    $u = User::factory()->create();
    $p = bookmarkable();

    $this->actingAs($u)->postJson("/products/{$p->slug}/bookmark")->assertOk()->assertJson(['bookmarked' => true]);
    $this->actingAs($u)->postJson("/products/{$p->slug}/bookmark")->assertOk()->assertJson(['bookmarked' => true]);
    expect(DB::table('bookmarks')->where('user_id', $u->id)->count())->toBe(1);

    $this->actingAs($u)->deleteJson("/products/{$p->slug}/bookmark")->assertOk()->assertJson(['bookmarked' => false]);
    $this->actingAs($u)->deleteJson("/products/{$p->slug}/bookmark")->assertOk();
    expect(DB::table('bookmarks')->count())->toBe(0);
});

it('the database enforces one bookmark per user and product (ON CONFLICT never 500s)', function () {
    $u = User::factory()->create();
    $p = bookmarkable();
    $add = fn () => app(\App\Domain\Community\Actions\SetBookmark::class)->handle($u, $p, true);

    expect($add())->toBeTrue()->and($add())->toBeFalse();
    expect(fn () => DB::table('bookmarks')->insert(['user_id' => $u->id, 'product_id' => $p->id]))->toThrow(\Illuminate\Database\UniqueConstraintViolationException::class);
});

it('only published products can be bookmarked, but a saved one can always be removed', function () {
    $u = User::factory()->create();
    $draft = Product::factory()->create();
    $this->actingAs($u)->postJson("/products/{$draft->slug}/bookmark")->assertNotFound();

    $p = bookmarkable();
    $this->actingAs($u)->postJson("/products/{$p->slug}/bookmark")->assertOk();
    $p->update(['status' => \App\Domain\Catalog\Enums\ProductStatus::Suspended]);
    $this->actingAs($u)->deleteJson("/products/{$p->slug}/bookmark")->assertOk();
    expect(DB::table('bookmarks')->count())->toBe(0);
});

it('the dashboard lists only the signed-in user\'s own bookmarks', function () {
    [$a, $b] = [User::factory()->create(), User::factory()->create()];
    [$mine, $theirs] = [bookmarkable(['name' => 'Mine Only']), bookmarkable(['name' => 'Theirs Only'])];
    $this->actingAs($a)->postJson("/products/{$mine->slug}/bookmark");
    $this->actingAs($b)->postJson("/products/{$theirs->slug}/bookmark");

    $this->actingAs($a)->get('/dashboard/bookmarks')->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard/Bookmarks')
        ->has('products.data', 1)
        ->where('products.data.0.slug', $mine->slug)
        ->where('products.data.0.viewer_bookmarked', true));

    auth()->logout();
    $this->get('/dashboard/bookmarks')->assertRedirect('/login');
});

it('nobody can see another user\'s bookmarks: not on the profile, not via a query string', function () {
    [$a, $b] = [User::factory()->create(), User::factory()->create()];
    $p = bookmarkable();
    $this->actingAs($b)->postJson("/products/{$p->slug}/bookmark");
    app(\App\Domain\Identity\Actions\ProvisionNewUser::class)->profileFor($b);

    $this->actingAs($a)->get('/u/'.$b->fresh()->profile->username)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Users/Show')->missing('bookmarks')->missing('profile.bookmarks'));
    $this->actingAs($a)->get('/dashboard/bookmarks?user_id='.$b->id)->assertInertia(fn (Assert $page) => $page->has('products.data', 0));
    $this->actingAs($a)->get('/products/'.$p->slug)->assertInertia(fn (Assert $page) => $page->where('product.viewer_bookmarked', false));
    $this->actingAs($b)->get('/products/'.$p->slug)->assertInertia(fn (Assert $page) => $page->where('product.viewer_bookmarked', true));
});

it('cards in the directory carry viewer_bookmarked for the viewer only', function () {
    $u = User::factory()->create();
    $p = bookmarkable();
    $this->actingAs($u)->postJson("/products/{$p->slug}/bookmark");

    $this->actingAs($u)->get('/products')->assertInertia(fn (Assert $page) => $page->where('products.data.0.viewer_bookmarked', true));
    auth()->logout();
    $this->get('/products')->assertInertia(fn (Assert $page) => $page->where('products.data.0.viewer_bookmarked', false));
});

it('merging products moves bookmarks and keeps one per user', function () {
    [$a, $b] = [User::factory()->create(), User::factory()->create()];
    [$keep, $drop] = [bookmarkable(), bookmarkable()];
    foreach ([[$a, $keep], [$a, $drop], [$b, $drop]] as [$u, $p]) {
        app(\App\Domain\Community\Actions\SetBookmark::class)->handle($u, $p, true);
    }

    app(MergeProducts::class)->handle(roleUser('admin'), $keep, $drop);

    expect(DB::table('bookmarks')->where('product_id', $keep->id)->pluck('user_id')->sort()->values()->all())->toBe(collect([$a->id, $b->id])->sort()->values()->all())
        ->and(DB::table('bookmarks')->where('product_id', $drop->id)->count())->toBe(0);
});

it('throttles bookmark writes', function () {
    $u = User::factory()->create();
    $p = bookmarkable();
    for ($i = 0; $i < 60; $i++) {
        $this->actingAs($u)->postJson("/products/{$p->slug}/bookmark")->assertOk();
    }
    $this->actingAs($u)->postJson("/products/{$p->slug}/bookmark")->assertStatus(429);
});
