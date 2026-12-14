<?php

namespace App\Policies;

use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Models\Role;
use App\Models\User;

/** Role matrix documented in docs/ADMIN.md. (Super Admin is allowed earlier by Gate::before.) */
class ProductPolicy
{
    private function moderates(User $u): bool
    {
        return $u->hasAnyRole([Role::MODERATOR, Role::ADMIN, Role::SUPER_ADMIN]);
    }

    private function administers(User $u): bool
    {
        return $u->hasAnyRole([Role::ADMIN, Role::SUPER_ADMIN]);
    }

    public function viewAny(User $u): bool
    {
        return $this->moderates($u);
    }

    public function view(User $u, Product $p): bool
    {
        return $this->moderates($u);
    }

    public function approve(User $u, Product $p): bool
    {
        return $this->moderates($u);
    }

    public function reject(User $u, Product $p): bool
    {
        return $this->moderates($u);
    }

    public function suspend(User $u, Product $p): bool
    {
        return $this->moderates($u);
    }

    public function unsuspend(User $u, Product $p): bool
    {
        return $this->moderates($u);
    }

    public function create(User $u): bool
    {
        return $this->administers($u);
    }

    public function update(User $u, Product $p): bool
    {
        return $this->administers($u) || ($u->hasVerifiedEmail() && $p->owner_id === $u->id);
    }

    public function feature(User $u, Product $p): bool
    {
        return $this->administers($u);
    }

    public function merge(User $u, Product $p): bool
    {
        return $this->administers($u);
    }
}
