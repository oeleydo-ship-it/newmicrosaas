<?php

namespace App\Domain\Discovery\Policies;

use App\Domain\Discovery\Models\ProductCollection;
use App\Models\User;

class CollectionPolicy
{
    public function view(?User $user, ProductCollection $collection): bool
    {
        if ($collection->is_public) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $collection->user_id === $user->id || $user->hasAnyRole(['admin', 'super_admin']);
    }

    public function update(User $user, ProductCollection $collection): bool
    {
        return $collection->user_id === $user->id || $user->hasAnyRole(['admin', 'super_admin']);
    }

    public function delete(User $user, ProductCollection $collection): bool
    {
        return $this->update($user, $collection);
    }
}
