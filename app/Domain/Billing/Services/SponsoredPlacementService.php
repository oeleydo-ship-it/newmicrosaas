<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\SponsoredPlacement;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Presenters\ProductCardPresenter;

/**
 * Returns active sponsored placements for a slot as a SEPARATE array.
 * Sponsored items are never merged into organic rankings, and always return [] when monetization is disabled.
 */
final class SponsoredPlacementService
{
    /** @return list<array<string, mixed>> */
    public static function activeForSlot(string $slot, int $limit = 3): array
    {
        if (! Monetization::isEnabled()) {
            return [];
        }

        $now = now();

        return SponsoredPlacement::query()
            ->where('slot', $slot)
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->whereHas('product', fn ($q) => $q->where('status', ProductStatus::Published->value))
            ->with(['product.categories:id,name,slug'])
            ->latest('starts_at')
            ->limit($limit)
            ->get()
            ->map(function (SponsoredPlacement $p) {
                $card = ProductCardPresenter::card($p->product);
                $card['is_sponsored'] = true;
                $card['placement_id'] = $p->id;
                $card['slot'] = $p->slot;

                return $card;
            })
            ->values()
            ->all();
    }
}
