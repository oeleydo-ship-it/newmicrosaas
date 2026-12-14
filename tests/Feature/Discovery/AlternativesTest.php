<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Discovery\Services\AlternativesFinder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('excludes products in the same broad category when there is no tag or feature overlap', function () {
    $cat = Category::factory()->create(['name' => 'AI Writing']);
    $tagA = Tag::factory()->create(['name' => 'copywriting']);
    $tagB = Tag::factory()->create(['name' => 'translation']);

    $target = Product::factory()->published()->create(['name' => 'TargetWriter']);
    $target->categories()->attach($cat->id);
    $target->tags()->attach($tagA->id);

    $noOverlap = Product::factory()->published()->create(['name' => 'SameCatNoTag']);
    $noOverlap->categories()->attach($cat->id);
    $noOverlap->tags()->attach($tagB->id);

    $withTagOverlap = Product::factory()->published()->create(['name' => 'SharedTagAlt']);
    $withTagOverlap->categories()->attach($cat->id);
    $withTagOverlap->tags()->attach($tagA->id);

    $withFeatureOverlap = Product::factory()->published()->create(['name' => 'SharedFeatureAlt']);
    $withFeatureOverlap->categories()->attach($cat->id);
    $target->features()->create(['title' => 'SEO Briefs', 'sort_order' => 0]);
    $withFeatureOverlap->features()->create(['title' => '  seo briefs ', 'sort_order' => 0]);

    $found = app(AlternativesFinder::class)->for($target);
    $ids = $found->pluck('id')->all();

    expect($ids)->toContain($withTagOverlap->id)
        ->toContain($withFeatureOverlap->id)
        ->not->toContain($noOverlap->id)
        ->not->toContain($target->id);
});

it('pins admin-curated alternatives first ahead of automatic matches and excludes unpublished ones', function () {
    $cat = Category::factory()->create();
    $tag1 = Tag::factory()->create();
    $tag2 = Tag::factory()->create();

    $target = Product::factory()->published()->create(['name' => 'TargetApp']);
    $target->categories()->attach($cat->id);
    $target->tags()->attach([$tag1->id, $tag2->id]);

    $autoHigh = Product::factory()->published()->create(['name' => 'AutoHighOverlap', 'votes_count' => 100]);
    $autoHigh->categories()->attach($cat->id);
    $autoHigh->tags()->attach([$tag1->id, $tag2->id]);

    $curated = Product::factory()->published()->create(['name' => 'CuratedPick', 'votes_count' => 1]);
    $draftCurated = Product::factory()->create(['name' => 'DraftCurated']);

    $admin = roleUser('admin');
    $this->actingAs($admin)->post("/admin/products/{$target->id}/alternatives", [
        'alternative_product_id' => $curated->id,
        'position' => 0,
    ])->assertRedirect();

    DB::table('product_alternatives')->insert([
        'product_id' => $target->id,
        'alternative_product_id' => $draftCurated->id,
        'position' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $found = app(AlternativesFinder::class)->for($target);
    expect($found->pluck('id')->all())->toBe([$curated->id, $autoHigh->id]);

    $this->get("/products/{$target->slug}/alternatives")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Alternatives')
            ->has('alternatives', 2)
            ->where('alternatives.0.slug', $curated->slug)
            ->where('alternatives.0.is_curated', true));
});
