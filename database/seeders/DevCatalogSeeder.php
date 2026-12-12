<?php

namespace Database\Seeders;

use App\Domain\Catalog\Enums\PricingModel;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductFeature;
use App\Domain\Catalog\Models\Tag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Local development sample catalog: clearly fictional products on .example domains.
 * Refuses to run outside the local environment. Deterministic and idempotent.
 */
class DevCatalogSeeder extends Seeder
{
    private const PREFIXES = ['Nova', 'Lumen', 'Quanta', 'Pixel', 'Orbit', 'Zephyr', 'Cobalt', 'Mosaic', 'Ember', 'Vertex'];

    private const SUFFIXES = ['Flow', 'Forge', 'Pilot', 'Desk', 'Base', 'Loop', 'Works'];

    private const TAGS = ['ai', 'api', 'no-code', 'open-source', 'collaboration', 'automation', 'analytics', 'mobile', 'enterprise', 'startup', 'chatbot', 'integrations'];

    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $this->call(CategorySeeder::class);

        $categories = Category::query()->orderBy('sort_order')->get();
        $tags = collect(self::TAGS)->map(fn ($t) => Tag::query()->firstOrCreate(['slug' => $t], ['name' => $t]));
        $pricing = array_column(PricingModel::cases(), 'value');
        $types = array_column(ProductType::cases(), 'value');
        // Mostly published, with enough other states to demonstrate that they stay hidden.
        $statuses = [...array_fill(0, 38, ProductStatus::Published), ...array_fill(0, 4, ProductStatus::Draft), ...array_fill(0, 4, ProductStatus::Pending), ...array_fill(0, 2, ProductStatus::Rejected), ...array_fill(0, 2, ProductStatus::Suspended)];

        // Seed a local generator, not the global RNG.
        $rng = new Randomizer(new Mt19937(1234));
        for ($i = 0; $i < 50; $i++) {
            $name = self::PREFIXES[$i % 10].self::SUFFIXES[intdiv($i, 10) + ($i % 2)];
            $slug = Str::slug($name);
            $status = $statuses[$i];
            $published = $status === ProductStatus::Published;
            $reviews = $published ? $rng->getInt(0, 40) : 0;
            $category = $categories[$i % $categories->count()];

            $product = Product::query()->updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'tagline' => "{$name}: a fictional {$category->name} product for demos.",
                'description' => "{$name} is sample data for local development. It does not exist.\n\nUse it to try filtering, sorting and the detail page.",
                'website_url' => 'https://'.$slug.'.example',
                'status' => $status,
                'pricing_model' => $pricing[$rng->getInt(0, count($pricing) - 1)],
                'product_type' => $types[$rng->getInt(0, count($types) - 1)],
                'is_featured' => $published && $i % 9 === 0,
                'featured_at' => $published && $i % 9 === 0 ? now() : null,
                'votes_count' => $published ? $rng->getInt(0, 300) : 0,
                'reviews_count' => $reviews,
                'rating_avg' => $reviews > 0 ? round($rng->getInt(20, 50) / 10, 2) : null,
                'weighted_rating' => $reviews > 0 ? round($rng->getInt(20, 50) / 10, 4) : null,
                'published_at' => $published ? now()->subDays($rng->getInt(0, 90)) : null,
            ]);

            $product->syncCategories(array_values(array_unique([$category->id, $categories[($i + 3) % $categories->count()]->id])));
            $product->tags()->sync(array_slice($rng->shuffleArray($tags->pluck('id')->all()), 0, 3));

            if ($product->features()->doesntExist()) {
                foreach (['Fast setup', 'Team sharing', 'Usage insights'] as $n => $title) {
                    ProductFeature::query()->create(['product_id' => $product->id, 'title' => $title, 'description' => "Sample feature for {$name}.", 'sort_order' => $n]);
                }
            }
        }
    }
}
