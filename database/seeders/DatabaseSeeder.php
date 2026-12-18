<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleSeeder::class);
        $this->call(CategorySeeder::class); // reference data, all environments
        $this->call(PopularSaasSeeder::class); // well-known real SaaS products with their official links

        // DevSeeder and DevCatalogSeeder are no-ops outside the local environment.
        $this->call(DevSeeder::class);
        $this->call(DevCatalogSeeder::class);
    }
}
