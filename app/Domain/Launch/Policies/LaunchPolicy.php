<?php

namespace App\Domain\Launch\Policies;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Launch\Models\Launch;
use App\Models\User;

class LaunchPolicy
{
    public function view(?User $user, Launch $launch): bool
    {
        $product = $launch->product;
        if ($launch->status->isPublic() && $product !== null && $product->status === ProductStatus::Published) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        if ($user->hasAnyRole(['moderator', 'admin', 'super_admin'])) {
            return true;
        }

        return ($product !== null && ($product->owner_id === $user->id || $product->submitted_by === $user->id))
            || $launch->created_by === $user->id;
    }

    public function create(User $user, Product $product): bool
    {
        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            return true;
        }

        return $product->owner_id === $user->id || $product->submitted_by === $user->id;
    }

    public function update(User $user, Launch $launch): bool
    {
        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            return true;
        }

        $product = $launch->product;

        return $product !== null
            && ($product->owner_id === $user->id || $product->submitted_by === $user->id || $launch->created_by === $user->id)
            && $launch->status->isEditableByOwner();
    }

    public function delete(User $user, Launch $launch): bool
    {
        return $this->update($user, $launch);
    }

    public function moderate(User $user, Launch $launch): bool
    {
        return $user->hasAnyRole(['moderator', 'admin', 'super_admin']);
    }
}
