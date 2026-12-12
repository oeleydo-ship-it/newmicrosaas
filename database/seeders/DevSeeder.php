<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local development data only. Refuses to run in any other environment.
 */
class DevSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $this->call(RoleSeeder::class);

        $user = User::updateOrCreate(
            ['email' => 'superadmin@example.test'],
            ['name' => 'Dev Super Admin', 'password' => Hash::make('dev-super-admin-password'), 'email_verified_at' => now()],
        );

        $user->assignRole(Role::SUPER_ADMIN);
        $user->profile()->firstOrCreate([], ['username' => 'dev_super_admin']);

        // A regular verified user for trying the submission flow (and the Playwright e2e). Local only, like the rest.
        $member = User::updateOrCreate(
            ['email' => 'member@example.test'],
            ['name' => 'Dev Member', 'password' => Hash::make('dev-member-password'), 'email_verified_at' => now()],
        );
        $member->assignRole(Role::USER);
        $member->profile()->firstOrCreate([], ['username' => 'dev_member']);
    }
}
