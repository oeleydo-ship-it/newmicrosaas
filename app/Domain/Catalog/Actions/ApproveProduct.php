<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/** Draft | Pending -> Published. A Suspended product must be unsuspended; Rejected must be resubmitted first. */
class ApproveProduct
{
    use ChangesProductStatus;

    public const FROM = [ProductStatus::Draft, ProductStatus::Pending];

    public function handle(User $actor, Product $product): Product
    {
        if ($product->submitted_by !== null && $product->submitted_by === $actor->id && ! $actor->hasRole(\App\Domain\Identity\Models\Role::SUPER_ADMIN)) {
            throw new AuthorizationException("You can't moderate your own submission.");
        }

        $published = $this->transition($actor, $product, 'product.approved', self::FROM, ProductStatus::Published);

        if ($published->last_verified_at === null) {
            $published->forceFill(['last_verified_at' => now()])->saveQuietly();
        }

        app(\App\Domain\Forum\Actions\EnsureLaunchForumThread::class)->handle($published, $actor);

        return $published;
    }
}
