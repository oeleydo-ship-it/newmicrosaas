<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RoleSeeder::class);

        // DevSeeder is a no-op outside the local environment.
        $this->call(DevSeeder::class);
    }
}
