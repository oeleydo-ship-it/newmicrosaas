<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\ProductComment;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('posts root comments, nested replies, upvotes, flags maker, and enforces delete authorization', function () {
    $maker = User::factory()->create(['email_verified_at' => now()]);
    $member = User::factory()->create(['email_verified_at' => now()]);
    $other = User::factory()->create(['email_verified_at' => now()]);
    $mod = roleUser('moderator');

    $product = Product::factory()->published()->create(['owner_id' => $maker->id]);

    // Member posts a root comment
    $this->actingAs($member)
        ->post("/products/{$product->slug}/comments", ['body' => 'Does this support Linux Wayland out of the box?'])
        ->assertRedirect();

    $root = ProductComment::where('product_id', $product->id)->firstOrFail();

    // Maker replies to member's comment
    $this->actingAs($maker)
        ->post("/products/{$product->slug}/comments", [
            'body' => 'Yes! Full Wayland and X11 support is built in.',
            'parent_id' => $root->id,
        ])
        ->assertRedirect();

    // Upvote and un-upvote toggle
    $this->actingAs($maker)
        ->postJson("/product-comments/{$root->id}/upvote")
        ->assertOk()
        ->assertJson(['upvoted' => true, 'upvotes_count' => 1]);

    $this->actingAs($maker)
        ->postJson("/product-comments/{$root->id}/upvote")
        ->assertOk()
        ->assertJson(['upvoted' => false, 'upvotes_count' => 0]);

    // Product page renders nested comments with is_maker flag
    $this->get("/products/{$product->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Show')
            ->has('comments', 1)
            ->where('comments.0.is_maker', false)
            ->has('comments.0.replies', 1)
            ->where('comments.0.replies.0.is_maker', true)
        );

    // Unrelated user cannot delete comment
    $this->actingAs($other)->delete("/product-comments/{$root->id}")->assertForbidden();

    // Moderator can delete comment
    $this->actingAs($mod)->delete("/product-comments/{$root->id}")->assertRedirect();
    expect(ProductComment::whereKey($root->id)->exists())->toBeFalse();
});
