<?php

use App\Domain\Catalog\Services\HomeFeed;
use Database\Seeders\PopularSaasSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Gives the seeded popular-SaaS listings their brand icon (public/brand-logos/{slug}.png) on the next `migrate`.
     * Only listings without a logo, and only when the listing still points at the catalog's website (a maker's own
     * product that happens to share a slug keeps its letter placeholder). Never overwrites an uploaded logo.
     */
    public function up(): void
    {
        $sites = [];
        foreach (PopularSaasSeeder::catalog() as $rows) {
            foreach ($rows as $row) {
                $sites[Str::slug($row[0])] = $row[1];
            }
        }

        $host = fn (?string $u) => strtolower((string) preg_replace('/^www\./', '', (string) parse_url((string) $u, PHP_URL_HOST)));

        $updated = 0;
        DB::table('products')
            ->whereIn('slug', array_keys($sites))
            ->whereNull('logo_path')
            ->orderBy('id')
            ->get(['id', 'slug', 'website_url'])
            ->each(function ($p) use ($sites, $host, &$updated) {
                $logo = PopularSaasSeeder::brandLogo($p->slug);
                if ($logo === null || $host($p->website_url) === '' || $host($p->website_url) !== $host($sites[$p->slug])) {
                    return;
                }
                $updated += DB::table('products')->where('id', $p->id)->whereNull('logo_path')->update(['logo_path' => $logo]);
            });

        if ($updated > 0) {
            HomeFeed::forget();
        }
    }

    public function down(): void
    {
        DB::table('products')->where('logo_path', 'like', '/brand-logos/%')->update(['logo_path' => null]);
    }
};
