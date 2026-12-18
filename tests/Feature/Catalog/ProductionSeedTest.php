<?php

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PopularSaasSeeder;
use Database\Seeders\ProductionSeeder;
use Illuminate\Support\Facades\DB;

it('seeds described categories and the popular SaaS catalog in production, idempotently', function () {
    $this->seed(ProductionSeeder::class);
    $counts = [Category::count(), Product::count(), DB::table('product_alternatives')->count()];
    $this->seed(ProductionSeeder::class);

    expect([Category::count(), Product::count(), DB::table('product_alternatives')->count()])->toBe($counts)
        ->and(Category::count())->toBe(count(CategorySeeder::CATEGORIES))
        ->and(Category::query()->whereNull('description')->orWhere('description', '')->count())->toBe(0)
        ->and(Product::count())->toBe(count(PopularSaasSeeder::slugs()));

    $hubspot = Product::query()->where('slug', 'hubspot-crm')->with('categories', 'links')->sole();
    expect($hubspot->status)->toBe(ProductStatus::Published)
        ->and($hubspot->website_url)->toBe('https://www.hubspot.com')
        ->and($hubspot->links->pluck('url')->all())->toBe(['https://www.hubspot.com'])
        ->and($hubspot->categories->pluck('name')->all())->toContain('CRM')
        ->and($hubspot->alternatives_to)->not->toBeEmpty();
    expect(DB::table('product_alternatives')->where('product_id', $hubspot->id)->count())->toBeGreaterThan(0);
});

it('never overwrites an existing listing or an admin-written category description', function () {
    $category = Category::query()->updateOrCreate(['slug' => 'crm'], ['name' => 'CRM', 'description' => 'Written by our editor.']);
    $existing = Product::factory()->create(['slug' => 'salesforce', 'name' => 'Salesforce', 'tagline' => 'Edited by the owner']);

    $this->seed(ProductionSeeder::class);

    expect($category->fresh()->description)->toBe('Written by our editor.')
        ->and($existing->fresh()->tagline)->toBe('Edited by the owner')
        ->and(Product::where('slug', 'salesforce')->count())->toBe(1);
});
