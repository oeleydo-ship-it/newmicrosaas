<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Safe production seeder: seeds ONLY system roles/permissions and baseline categories.
 * Never creates demo accounts or invented products.
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        $categories = [
            ['name' => 'AI Writing', 'slug' => 'ai-writing', 'sort_order' => 1],
            ['name' => 'Developer Tools', 'slug' => 'developer-tools', 'sort_order' => 2],
            ['name' => 'Design & Creative', 'slug' => 'design-creative', 'sort_order' => 3],
            ['name' => 'Productivity', 'slug' => 'productivity', 'sort_order' => 4],
            ['name' => 'Marketing & SEO', 'slug' => 'marketing-seo', 'sort_order' => 5],
            ['name' => 'Data & Analytics', 'slug' => 'data-analytics', 'sort_order' => 6],
            ['name' => 'Customer Support', 'slug' => 'customer-support', 'sort_order' => 7],
            ['name' => 'AI Agents', 'slug' => 'ai-agents', 'sort_order' => 8],
        ];

        foreach ($categories as $cat) {
            Category::query()->firstOrCreate(
                ['slug' => $cat['slug']],
                ['name' => $cat['name'], 'sort_order' => $cat['sort_order']],
            );
        }
    }
}
