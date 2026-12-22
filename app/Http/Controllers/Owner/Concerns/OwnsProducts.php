<?php

namespace App\Http\Controllers\Owner\Concerns;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Owner\Models\ProductOwner;
use App\Models\User;
use Illuminate\Support\Collection;

/** Products the signed-in user may manage: primary owner or team member. */
trait OwnsProducts
{
    /** @return Collection<int, Product> */
    protected function ownedProducts(User $user, bool $publishedOnly = false): Collection
    {
        $team = ProductOwner::query()->where('user_id', $user->id)->pluck('product_id');

        return Product::query()
            ->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereIn('id', $team))
            ->when($publishedOnly, fn ($q) => $q->where('status', ProductStatus::Published->value))
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'website_url', 'status', 'owner_id', 'submitted_by', 'logo_path', 'updated_at']);
    }

    protected function assertOwns(User $user, Product $product): void
    {
        $owns = $product->owner_id === $user->id
            || ProductOwner::query()->where('user_id', $user->id)->where('product_id', $product->id)->exists();

        abort_unless($owns, 403);
    }

    protected function isPublished(Product $product): bool
    {
        $status = $product->status instanceof \BackedEnum ? $product->status->value : $product->status;

        return $status === ProductStatus::Published->value;
    }
}
