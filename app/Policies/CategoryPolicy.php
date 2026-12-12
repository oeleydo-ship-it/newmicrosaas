<?php

namespace App\Policies;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Models\Role;
use App\Models\User;

/** Admin and Super Admin only (Moderators cannot manage taxonomy). Super Admin is allowed earlier by Gate::before. */
class CategoryPolicy
{
    private function administers(User $u): bool
    {
        return $u->hasAnyRole([Role::ADMIN, Role::SUPER_ADMIN]);
    }

    public function viewAny(User $u): bool
    {
        return $this->administers($u);
    }

    public function create(User $u): bool
    {
        return $this->administers($u);
    }

    public function update(User $u, Category $m): bool
    {
        return $this->administers($u);
    }

    public function delete(User $u, Category $m): bool
    {
        return $this->administers($u);
    }
}
