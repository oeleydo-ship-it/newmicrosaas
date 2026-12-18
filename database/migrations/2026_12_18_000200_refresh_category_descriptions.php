<?php

use App\Domain\Catalog\Services\HomeFeed;
use Database\Seeders\CategorySeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Adds the new reference categories and fills empty/default descriptions (admin-written ones are kept). */
    public function up(): void
    {
        (new CategorySeeder)->run();
        HomeFeed::forget();
    }

    public function down(): void
    {
        // Reference data is kept on rollback.
    }
};
