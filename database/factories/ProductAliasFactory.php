<?php

namespace Database\Factories;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlias;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductAlias> */
class ProductAliasFactory extends Factory
{
    protected $model = ProductAlias::class;

    public function definition(): array
    {
        return ['product_id' => Product::factory(), 'domain' => fake()->unique()->domainName(), 'kind' => 'alias'];
    }
}
