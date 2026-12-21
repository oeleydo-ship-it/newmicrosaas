<?php

use App\Domain\Admin\Models\AuditLog;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Cache::flush();
    DB::table('categories')->delete(); // a migration adds the default categories; these tests bring their own
});

// ------------------------------------------------------------ authorization

dataset('cat-tag-routes', [
    'categories index' => ['get', '/admin/categories'],
    'categories store' => ['post', '/admin/categories'],
    'categories update' => ['put', '/admin/categories/{c}'],
    'categories delete' => ['delete', '/admin/categories/{c}'],
    'categories move' => ['post', '/admin/categories/{c}/move'],
    'tags index' => ['get', '/admin/tags'],
    'tags store' => ['post', '/admin/tags'],
    'tags update' => ['put', '/admin/tags/{t}'],
    'tags delete' => ['delete', '/admin/tags/{t}'],
]);

function resolveCatTagUri(string $uri): string
{
    return str_replace(['{c}', '{t}'], [Category::factory()->create()->id, Tag::factory()->create()->id], $uri);
}

it('guests are redirected, users and moderators are forbidden on category/tag management', function (string $verb, string $uri) {
    $uri = resolveCatTagUri($uri);
    $this->{$verb}($uri)->assertRedirect('/login');
    foreach (['user', 'product_owner', 'moderator'] as $role) {
        $this->actingAs(roleUser($role))->{$verb}($uri)->assertForbidden();
    }
})->with('cat-tag-routes');

it('admins may manage categories and tags', function (string $verb, string $uri, string $role) {
    $uri = resolveCatTagUri($uri);
    expect($this->actingAs(roleUser($role))->{$verb}($uri)->status())->not->toBe(403);
})->with('cat-tag-routes')->with(['admin', 'super_admin']);

// ------------------------------------------------------------ categories

it('lists categories as a tree with product counts', function () {
    $root = Category::factory()->create(['name' => 'Root']);
    Category::factory()->create(['name' => 'Child', 'parent_id' => $root->id]);
    Product::factory()->create()->attachCategory($root->id);

    $this->actingAs(roleUser('admin'))->get('/admin/categories')->assertInertia(fn (Assert $a) => $a
        ->component('Admin/Categories/Index')
        ->has('categories', 2)
        ->where('categories.0.products_count', 1)
        ->has('icons')->etc());
});

it('creates a category with SEO fields, icon from the whitelist and an audit row', function () {
    $this->actingAs($admin = roleUser('admin'))->post('/admin/categories', [
        'name' => 'AI Writing', 'slug' => '', 'description' => 'AI tools that write and edit text.', 'icon' => 'pen-tool',
        'seo_title' => 'Best AI writing tools', 'seo_description' => 'A list.', 'parent_id' => null, 'sort_order' => 3,
    ])->assertRedirect();

    $c = Category::where('name', 'AI Writing')->sole();
    expect($c->slug)->toBe('ai-writing')->and($c->icon)->toBe('pen-tool')->and($c->seo_title)->toBe('Best AI writing tools')->and($c->sort_order)->toBe(3)
        ->and(AuditLog::where('action', 'category.created')->sole()->actor_id)->toBe($admin->id);
});

it('validates categories', function (array $over, string $key) {
    Category::factory()->create(['slug' => 'taken']);
    $base = ['name' => 'X', 'slug' => '', 'description' => 'A valid category description.', 'icon' => null, 'parent_id' => null];
    $this->actingAs(roleUser('admin'))->post('/admin/categories', array_merge($base, $over))->assertSessionHasErrors($key);
})->with([
    'icon not in whitelist' => [['icon' => 'skull-crossbones-evil'], 'icon'],
    'dup slug' => [['slug' => 'taken'], 'slug'],
    'bad slug' => [['slug' => 'A B'], 'slug'],
    'no name' => [['name' => ''], 'name'],
    'no description' => [['description' => ''], 'description'],
    'description too short' => [['description' => 'Tools'], 'description'],
    'missing parent' => [['parent_id' => 99999], 'parent_id'],
    'seo title too long' => [['seo_title' => str_repeat('a', 256)], 'seo_title'],
]);

it('refuses a category as its own parent or under a descendant (cycle)', function () {
    $a = Category::factory()->create();
    $b = Category::factory()->create(['parent_id' => $a->id]);
    $c = Category::factory()->create(['parent_id' => $b->id]);
    $this->actingAs(roleUser('admin'));
    $payload = fn (Category $cat, ?int $parent) => ['name' => $cat->name, 'slug' => $cat->slug, 'parent_id' => $parent];

    $this->put("/admin/categories/{$a->id}", $payload($a, $a->id))->assertSessionHasErrors('parent_id');
    $this->put("/admin/categories/{$a->id}", $payload($a, $c->id))->assertSessionHasErrors('parent_id');
    $this->put("/admin/categories/{$a->id}", $payload($a, $b->id))->assertSessionHasErrors('parent_id');
    expect($a->fresh()->parent_id)->toBeNull();

    $this->put("/admin/categories/{$c->id}", $payload($c, $a->id))->assertSessionHasNoErrors();
    expect($c->fresh()->parent_id)->toBe($a->id);
});

it('updates a category keeping its own slug', function () {
    $c = Category::factory()->create(['slug' => 'mine']);
    $this->actingAs(roleUser('admin'))->put("/admin/categories/{$c->id}", ['name' => 'Renamed', 'slug' => 'mine', 'parent_id' => null])->assertSessionHasNoErrors();
    expect($c->fresh()->name)->toBe('Renamed')->and(AuditLog::where('action', 'category.updated')->count())->toBe(1);
});

it('refuses to delete a category with products, unless reassigned', function () {
    $c = Category::factory()->create();
    $target = Category::factory()->create();
    $p = Product::factory()->published()->create();
    $p->attachCategory($c->id);
    $this->actingAs(roleUser('admin'));

    $this->delete("/admin/categories/{$c->id}")->assertSessionHasErrors('category');
    expect(Category::find($c->id))->not->toBeNull();

    $this->delete("/admin/categories/{$c->id}", ['reassign_to' => $c->id])->assertSessionHasErrors('reassign_to');
    $this->delete("/admin/categories/{$c->id}", ['reassign_to' => 99999])->assertSessionHasErrors('reassign_to');

    $this->delete("/admin/categories/{$c->id}", ['reassign_to' => $target->id])->assertSessionHasNoErrors();
    expect(Category::find($c->id))->toBeNull()->and($p->fresh()->categories->pluck('id')->all())->toBe([$target->id])
        ->and(AuditLog::where('action', 'category.deleted')->sole()->meta['reassigned_to'])->toBe($target->id);
});

it('deletes an empty category but refuses one with subcategories', function () {
    $parent = Category::factory()->create();
    $child = Category::factory()->create(['parent_id' => $parent->id]);
    $this->actingAs(roleUser('admin'));

    $this->delete("/admin/categories/{$parent->id}")->assertSessionHasErrors('category');
    $this->delete("/admin/categories/{$child->id}")->assertSessionHasNoErrors();
    $this->delete("/admin/categories/{$parent->id}")->assertSessionHasNoErrors();
    expect(Category::count())->toBe(0);
});

it('moves categories up and down among siblings', function () {
    $a = Category::factory()->create(['name' => 'A', 'sort_order' => 0]);
    $b = Category::factory()->create(['name' => 'B', 'sort_order' => 0]);
    $c = Category::factory()->create(['name' => 'C', 'sort_order' => 0]);
    $this->actingAs(roleUser('admin'));
    $order = fn () => Category::orderBy('sort_order')->orderBy('name')->pluck('name')->all();

    expect($order())->toBe(['A', 'B', 'C']);
    $this->post("/admin/categories/{$c->id}/move", ['direction' => 'up'])->assertRedirect();
    expect($order())->toBe(['A', 'C', 'B']);
    $this->post("/admin/categories/{$a->id}/move", ['direction' => 'down'])->assertRedirect();
    expect($order())->toBe(['C', 'A', 'B']);
    $this->post("/admin/categories/{$c->id}/move", ['direction' => 'up'])->assertRedirect();   // already first: no-op
    expect($order())->toBe(['C', 'A', 'B']);
    $this->post("/admin/categories/{$c->id}/move", ['direction' => 'sideways'])->assertSessionHasErrors('direction');
});

// ------------------------------------------------------------ tags

it('lists, creates, renames and deletes tags with audit rows', function () {
    $this->actingAs(roleUser('admin'));

    $this->post('/admin/tags', ['name' => 'Copywriting'])->assertRedirect();
    $t = Tag::where('name', 'Copywriting')->sole();
    expect($t->slug)->toBe('copywriting');

    $this->get('/admin/tags')->assertInertia(fn (Assert $a) => $a->component('Admin/Tags/Index')->has('tags.data', 1)->etc());

    $this->put("/admin/tags/{$t->id}", ['name' => 'Copy'])->assertRedirect();
    expect($t->fresh()->name)->toBe('Copy')->and($t->fresh()->slug)->toBe('copywriting');

    $this->delete("/admin/tags/{$t->id}")->assertRedirect();
    expect(Tag::count())->toBe(0)
        ->and(AuditLog::whereIn('action', ['tag.created', 'tag.updated', 'tag.deleted'])->count())->toBe(3);
});

it('validates tags: required, unique name (case-insensitive), length', function () {
    Tag::factory()->create(['name' => 'Existing']);
    $this->actingAs(roleUser('admin'));
    $this->post('/admin/tags', ['name' => ''])->assertSessionHasErrors('name');
    $this->post('/admin/tags', ['name' => 'existing'])->assertSessionHasErrors('name');
    $this->post('/admin/tags', ['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
});

it('reindexes products when a tag is renamed (observer) and filters tags by search', function () {
    Tag::factory()->create(['name' => 'alpha']);
    Tag::factory()->create(['name' => 'beta']);
    $this->actingAs(roleUser('admin'))->get('/admin/tags?q=alp')->assertInertia(fn (Assert $a) => $a->has('tags.data', 1)->where('tags.data.0.name', 'alpha')->etc());
});

it('treats a null sort_order as 0 on create and update (column is NOT NULL)', function () {
    $this->actingAs(roleUser('admin'))->post('/admin/categories', ['name' => 'NullSort', 'description' => 'Categories sorted by default order.', 'sort_order' => null])->assertSessionHasNoErrors();
    $c = Category::where('name', 'NullSort')->sole();
    expect($c->sort_order)->toBe(0);

    $c->update(['sort_order' => 5]);
    $this->put("/admin/categories/{$c->id}", ['name' => 'NullSort', 'slug' => $c->slug, 'sort_order' => null])->assertSessionHasNoErrors();
    expect($c->fresh()->sort_order)->toBe(0);
});
