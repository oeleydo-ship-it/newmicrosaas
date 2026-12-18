<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Safe production seeder: system roles/permissions, baseline categories (with descriptions) and the catalog of
 * well-known, real SaaS products (PopularSaasSeeder: official names and links only).
 * Never creates demo accounts or invented products.
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            CategorySeeder::class,
            PopularSaasSeeder::class,
        ]);
    }
}
