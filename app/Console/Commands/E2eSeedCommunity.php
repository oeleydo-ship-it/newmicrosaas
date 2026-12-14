<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Domain\Identity\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Fixture for the Playwright workflows B (voting) and C (review): a verified product owner and ONE fresh published
 * product they own, with no votes, reviews or bookmarks. Re-running recreates the product, so the specs can be repeated.
 * Local/testing only; touches nothing but the owner user and the product with slug e2e-community-product.
 */
class E2eSeedCommunity extends Command
{
    public const SLUG = 'e2e-community-product';

    public const OWNER_EMAIL = 'owner@example.test';

    protected $signature = 'e2e:seed-community';

    protected $description = 'Create the e2e product owner and a fresh published product for workflows B and C (local/testing only)';

    public function handle(ProvisionNewUser $provision): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('e2e:seed-community only runs in the local or testing environment.');

            return self::FAILURE;
        }

        $this->callSilent('db:seed', ['--class' => \Database\Seeders\RoleSeeder::class, '--force' => true]);

        $owner = User::updateOrCreate(
            ['email' => self::OWNER_EMAIL],
            ['name' => 'Dev Product Owner', 'password' => Hash::make(env('E2E_OWNER_PASSWORD', 'dev-owner-password')), 'email_verified_at' => now()],
        );
        $owner->forceFill(['email_verified_at' => now()])->save();
        $owner->assignRole(Role::USER);
        $profile = $provision->profileFor($owner);
        if ($profile->username !== 'dev_owner' && ! \App\Domain\Identity\Models\Profile::where('username', 'dev_owner')->exists()) {
            $profile->forceFill(['username' => 'dev_owner'])->save();
        }

        DB::transaction(function () use ($owner) {
            // forceDelete cascades votes, reviews (and their votes/reports/revisions) and bookmarks of the old fixture.
            Product::withTrashed()->where('slug', self::SLUG)->forceDelete();

            Product::query()->create([
                'owner_id' => $owner->id,
                'name' => 'E2E Community Product',
                'slug' => self::SLUG,
                'tagline' => 'A fixture product for the voting and review workflows',
                'description' => 'Created by php artisan e2e:seed-community. It is recreated on every run.',
                'website_url' => 'https://community-product.e2e.test',
                'status' => 'published',
                'published_at' => now(),
            ]);
        });
        HomeFeed::forget();

        $this->info('Seeded /products/'.self::SLUG.' owned by '.self::OWNER_EMAIL.'.');

        return self::SUCCESS;
    }
}
