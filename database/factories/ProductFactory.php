<?php

namespace Database\Factories;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'slug' => null,
            'tagline' => fake()->sentence(6),
            'description' => fake()->paragraph(),
            'website_url' => fake()->url(),
            'status' => ProductStatus::Draft,
            'is_featured' => false,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => ProductStatus::Published, 'published_at' => now()]);
    }

    public function status(ProductStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
