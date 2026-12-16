<?php

use App\Domain\Catalog\Services\HomeFeed;
use Database\Seeders\CategorySeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new CategorySeeder)->run();
        HomeFeed::forget();
    }

    public function down(): void
    {
        // Keep seeded reference categories on rollback.
    }
};
