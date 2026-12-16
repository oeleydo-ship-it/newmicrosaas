<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Safe production seeder: seeds ONLY system roles/permissions and baseline categories.
 * Never creates demo accounts or invented products.
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            CategorySeeder::class,
        ]);
    }
}
