<?php

namespace Database\Factories;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductLink> */
class ProductLinkFactory extends Factory
{
    protected $model = ProductLink::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'label' => fake()->word(),
            'url' => fake()->url(),
            'type' => 'docs',
        ];
    }
}
