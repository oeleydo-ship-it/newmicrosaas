<?php

namespace App\Domain\Community\Policies;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Community\Models\Review;
use App\Domain\Identity\Models\Role;
use App\Models\User;

/**
 * Authors edit/delete their own review; the verified owner (products.owner_id) may only respond. The owner and the
 * submitter have a conflict of interest and cannot review their product. (Super Admin passes Gate::before.)
 */
class ReviewPolicy
{
    public function create(User $u, Product $p): bool
    {
        return $p->status === ProductStatus::Published && ! $p->trashed()
            && $u->id !== $p->owner_id && $u->id !== $p->submitted_by;
    }

    public function update(User $u, Review $r): bool
    {
        return $u->id === $r->user_id && ! $r->isHidden() && ! $r->trashed();
    }

    /** A moderated (hidden) review cannot be deleted by its author, otherwise they could write a fresh one. */
    public function delete(User $u, Review $r): bool
    {
        return $this->update($u, $r);
    }

    public function respond(User $u, Review $r): bool
    {
        return $r->product->owner_id !== null && $u->id === $r->product->owner_id && $this->publicly($r);
    }

    public function vote(User $u, Review $r): bool
    {
        return $u->id !== $r->user_id && $this->publicly($r);
    }

    public function report(User $u, Review $r): bool
    {
        return $this->vote($u, $r);
    }

    public function hide(User $u, Review $r): bool
    {
        return $u->hasAnyRole([Role::MODERATOR, Role::ADMIN, Role::SUPER_ADMIN]);
    }

    public function unhide(User $u, Review $r): bool
    {
        return $this->hide($u, $r);
    }

    private function publicly(Review $r): bool
    {
        return ! $r->isHidden() && ! $r->trashed() && $r->product->status === ProductStatus::Published && ! $r->product->trashed();
    }
}
