<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Discovery\Models\ProductCollection;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('returns 404 on a private collection for guests and other users, but 200 for owner and admins', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($owner)->post('/collections', [
        'name' => 'Secret Stack',
        'description' => 'Internal picks',
        'is_public' => false,
    ])->assertRedirect();

    $collection = ProductCollection::sole();
    expect($collection->is_public)->toBeFalse();

    auth()->logout();
    $this->get("/collections/{$collection->slug}")->assertNotFound();
    $this->actingAs($other)->get("/collections/{$collection->slug}")->assertNotFound();

    $this->actingAs($owner)->get("/collections/{$collection->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Collections/Show')
            ->where('collection.name', 'Secret Stack')
            ->where('seo.noindex', true));

    $this->actingAs(roleUser('admin'))->get("/collections/{$collection->slug}")->assertOk();
});

it('persists product reordering in a collection and blocks non-owners from mutating it', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $p1 = Product::factory()->published()->create(['name' => 'First Tool']);
    $p2 = Product::factory()->published()->create(['name' => 'Second Tool']);
    $p3 = Product::factory()->published()->create(['name' => 'Third Tool']);

    $collection = ProductCollection::create([
        'user_id' => $owner->id,
        'name' => 'My AI Stack',
        'slug' => 'my-ai-stack',
        'is_public' => true,
    ]);

    foreach ([$p1, $p2, $p3] as $p) {
        $this->actingAs($owner)
            ->postJson("/collections/{$collection->slug}/products", ['product_id' => $p->id])
            ->assertCreated();
    }

    // Stranger cannot reorder, add, or delete.
    $this->actingAs($stranger)
        ->putJson("/collections/{$collection->slug}/reorder", ['product_ids' => [$p3->id, $p1->id, $p2->id]])
        ->assertForbidden();

    // Owner reorders to [p3, p1, p2].
    $this->actingAs($owner)
        ->putJson("/collections/{$collection->slug}/reorder", ['product_ids' => [$p3->id, $p1->id, $p2->id]])
        ->assertOk();

    auth()->logout();
    $this->get("/collections/{$collection->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Collections/Show')
            ->where('products.0.id', $p3->id)
            ->where('products.1.id', $p1->id)
            ->where('products.2.id', $p2->id));
});
