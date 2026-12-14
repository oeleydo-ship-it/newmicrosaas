<?php

use App\Contracts\AiSearchTranslator;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('ignores unknown categories and invalid pricing/tags returned by AI and never invents product IDs', function () {
    $realProduct = Product::factory()->published()->create(['name' => 'Nova Writer', 'pricing_model' => 'free']);
    $draftProduct = Product::factory()->create(['name' => 'Nova Draft', 'pricing_model' => 'free']);

    $this->app->bind(AiSearchTranslator::class, fn () => new class implements AiSearchTranslator
    {
        public function translate(string $query, array $allowedCategories, array $allowedTags, array $allowedPricing): array
        {
            return [
                'category' => 'hallucinated-category-slug',
                'pricing' => 'super-ultra-free',
                'tags' => ['nonexistent-tag'],
                'q' => 'Nova',
                // Prompt injection / hallucinated product IDs must be ignored.
                'product_ids' => [999999, $draftProduct->id ?? 888888],
                'products' => [['id' => 999999, 'name' => 'Invented Tool']],
            ];
        }
    });

    $res = $this->postJson('/search/ai', ['query' => 'free nova writing tool'])
        ->assertOk()
        ->json();

    expect($res['fallback'])->toBeFalse()
        ->and($res['filters']['category'])->toBeNull()
        ->and($res['filters']['pricing'])->toBeNull()
        ->and($res['filters']['tags'])->toBe([])
        ->and($res['filters']['q'])->toBe('Nova');

    $returnedIds = array_column($res['products'], 'id');
    expect($returnedIds)->toContain($realProduct->id)
        ->not->toContain(999999)
        ->not->toContain($draftProduct->id);

    // Every returned product ID must exist as a published product in the DB.
    foreach ($returnedIds as $id) {
        expect(Product::query()->where('id', $id)->where('status', 'published')->exists())->toBeTrue();
    }
});

it('falls back to keyword search when the AI translator fails', function () {
    $p = Product::factory()->published()->create(['name' => 'VectorDocs AI']);

    $this->app->bind(AiSearchTranslator::class, fn () => new class implements AiSearchTranslator
    {
        public function translate(string $query, array $allowedCategories, array $allowedTags, array $allowedPricing): array
        {
            throw new RuntimeException('Upstream AI 503');
        }
    });

    $res = $this->postJson('/search/ai', ['query' => 'VectorDocs'])
        ->assertOk()
        ->json();

    expect($res['fallback'])->toBeTrue()
        ->and($res['filters']['q'])->toBe('VectorDocs')
        ->and(array_column($res['products'], 'id'))->toContain($p->id);
});

it('applies validated category, pricing, and tag filters against published DB products', function () {
    $cat = Category::factory()->create(['name' => 'Code Assistants', 'slug' => 'code-assistants']);
    $tag = Tag::factory()->create(['name' => 'IDE', 'slug' => 'ide']);

    $match = Product::factory()->published()->create(['name' => 'CodeMate', 'pricing_model' => 'freemium']);
    $match->categories()->attach($cat->id);
    $match->tags()->attach($tag->id);

    $wrongPricing = Product::factory()->published()->create(['name' => 'CodePaid', 'pricing_model' => 'paid']);
    $wrongPricing->categories()->attach($cat->id);
    $wrongPricing->tags()->attach($tag->id);

    $this->app->bind(AiSearchTranslator::class, fn () => new class implements AiSearchTranslator
    {
        public function translate(string $query, array $allowedCategories, array $allowedTags, array $allowedPricing): array
        {
            return [
                'category' => 'code-assistants',
                'pricing' => 'freemium',
                'tags' => ['ide'],
                'q' => '',
            ];
        }
    });

    $res = $this->postJson('/search/ai', ['query' => 'freemium ide code assistant'])
        ->assertOk()
        ->json();

    expect($res['filters'])->toBe([
        'category' => 'code-assistants',
        'pricing' => 'freemium',
        'tags' => ['ide'],
        'q' => '',
    ]);
    expect(array_column($res['products'], 'id'))->toBe([$match->id]);
});

it('returns 404 when the AI search feature flag is disabled', function () {
    config(['ai.search_enabled' => false]);
    $this->postJson('/search/ai', ['query' => 'writing tools'])->assertNotFound();

    config(['ai.search_enabled' => true]);
    DB::table('platform_settings')->updateOrInsert(
        ['key' => 'ai_search_enabled'],
        ['value' => '0', 'created_at' => now(), 'updated_at' => now()],
    );
    $this->postJson('/search/ai', ['query' => 'writing tools'])->assertNotFound();
});

it('throttles AI search to 10 requests per minute per user', function () {
    $user = User::factory()->create();

    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($user)->postJson('/search/ai', ['query' => 'free ai tools'])->assertOk();
    }

    $this->actingAs($user)->postJson('/search/ai', ['query' => 'free ai tools'])->assertStatus(429);
});
