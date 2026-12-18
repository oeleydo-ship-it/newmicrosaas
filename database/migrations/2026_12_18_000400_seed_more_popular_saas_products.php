<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use Database\Seeders\PopularSaasSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Seeds the second wave of the SaaS catalog (PopularSaasSeeder::CATALOG_EXTENDED, ~175 more products) on the next `migrate`, so
     * production gets it with the normal deploy. Idempotent: existing listings (by slug or URL) are never touched.
     * Skipped under tests, where every test starts from an empty catalog.
     */
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        // Write first without touching the search engine, so an unreachable Meilisearch cannot fail the deploy.
        Product::withoutSyncingToSearch(fn () => (new PopularSaasSeeder)->run());
        HomeFeed::forget();

        try {
            Product::query()->whereIn('slug', PopularSaasSeeder::slugs())->searchable();
        } catch (\Throwable $e) {
            Log::warning('Popular SaaS seed (wave 2): search indexing skipped; run `php artisan scout:import "App\Domain\Catalog\Models\Product"`.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function down(): void
    {
        // Seeded listings are kept on rollback (they may have been claimed, reviewed or edited since).
    }
};
