<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /** @var array<string, string> */
    public const ROLES = [
        Role::SUPER_ADMIN => 'Super Admin',
        Role::ADMIN => 'Admin',
        Role::MODERATOR => 'Moderator',
        Role::PRODUCT_OWNER => 'Product Owner',
        Role::USER => 'User',
    ];

    /**
     * Route access uses role middleware; these permissions are for finer abilities later.
     *
     * Permissions per role. Super Admin bypasses all gates (see AppServiceProvider)
     * and is also granted every permission here for completeness.
     *
     * @return array<string, list<string>>
     */
    public static function matrix(): array
    {
        $user = ['products.submit', 'reviews.write', 'profile.manage'];
        $owner = [...$user, 'products.manage_own'];
        $moderator = [...$user, 'moderation.review', 'reviews.moderate', 'products.approve'];
        $admin = [...$moderator, 'products.manage_own', 'admin.dashboard', 'admin.settings', 'users.manage'];

        return [
            Role::USER => $user,
            Role::PRODUCT_OWNER => $owner,
            Role::MODERATOR => $moderator,
            Role::ADMIN => $admin,
            Role::SUPER_ADMIN => [...$admin, 'roles.manage'],
        ];
    }

    public function run(): void
    {
        $matrix = self::matrix();

        foreach (self::ROLES as $slug => $name) {
            $role = Role::updateOrCreate(['slug' => $slug], ['name' => $name]);

            $ids = collect($matrix[$slug])
                ->map(fn (string $permission) => Permission::firstOrCreate(['name' => $permission])->id);

            $role->permissions()->sync($ids);
        }
    }
}
