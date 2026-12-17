<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('allows owners and admins to upload multiple screenshots to a product gallery and delete them', function () {
    Storage::fake('local');
    config(['screenshots.disk' => 'local']);

    $owner = User::factory()->create(['email_verified_at' => now()]);
    $admin = roleUser('admin');

    $product = Product::create([
        'owner_id' => $owner->id,
        'name' => 'Gallery SaaS',
        'slug' => 'gallery-saas',
        'tagline' => 'Multi-screenshot product',
        'website_url' => 'https://gallery.example.com',
        'status' => ProductStatus::Published->value,
        'published_at' => now(),
    ]);

    // Owner uploads 1st and 2nd gallery screenshots
    $shot1 = UploadedFile::fake()->image('shot1.png', 800, 500);
    $shot2 = UploadedFile::fake()->image('shot2.png', 800, 500);

    $res1 = $this->actingAs($owner)
        ->postJson("/owner/products/{$product->id}/assets/gallery", ['file' => $shot1])
        ->assertOk()
        ->json();

    $res2 = $this->actingAs($owner)
        ->postJson("/owner/products/{$product->id}/assets/gallery", ['file' => $shot2])
        ->assertOk()
        ->json();

    expect($res1['id'])->not->toBeNull()
        ->and($res2['id'])->not->toBeNull()
        ->and(ProductImage::where('product_id', $product->id)->count())->toBe(2);

    // Admin adds a 3rd screenshot
    $shot3 = UploadedFile::fake()->image('shot3.png', 800, 500);
    $res3 = $this->actingAs($admin)
        ->postJson("/admin/products/{$product->id}/assets/gallery", ['file' => $shot3])
        ->assertOk()
        ->json();

    expect(ProductImage::where('product_id', $product->id)->count())->toBe(3);

    // Owner deletes the 2nd screenshot
    $this->actingAs($owner)
        ->deleteJson("/owner/products/{$product->id}/images/{$res2['id']}")
        ->assertOk()
        ->assertJson(['deleted' => true]);

    expect(ProductImage::where('product_id', $product->id)->count())->toBe(2);

    // Product detail page loads cleanly with the remaining screenshots
    $this->actingAs($owner)
        ->get('/products/gallery-saas')
        ->assertOk();
});
