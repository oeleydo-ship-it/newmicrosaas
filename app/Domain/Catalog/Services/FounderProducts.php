<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;

/**
 * Published listings a user owns or submitted, for founder attribution on profiles and thread author cards.
 * One query for any number of users; drafts, pending and rejected listings never appear.
 */
final class FounderProducts
{
    /**
     * @param  list<int>  $userIds
     * @return array<int, list<array{name: string, href: string, tagline: ?string, logo_url: ?string}>> keyed by user id
     */
    public static function forUsers(array $userIds, int $limitPerUser = 6): array
    {
        $userIds = array_values(array_unique(array_filter($userIds)));
        if ($userIds === []) {
            return [];
        }

        $rows = HomeFeed::published()
            ->where(fn ($q) => $q->whereIn('owner_id', $userIds)->orWhereIn('submitted_by', $userIds))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limitPerUser * count($userIds) * 2)
            ->get(['id', 'name', 'slug', 'tagline', 'logo_path', 'owner_id', 'submitted_by']);

        $out = [];
        foreach ($rows as $p) {
            /** @var Product $p */
            $card = [
                'name' => $p->name,
                'href' => '/products/'.$p->slug,
                'tagline' => $p->tagline,
                'logo_url' => ProductCardPresenter::logoUrl($p->logo_path),
            ];
            foreach (array_unique(array_filter([$p->owner_id, $p->submitted_by])) as $uid) {
                if (in_array($uid, $userIds, true) && count($out[$uid] ?? []) < $limitPerUser) {
                    $out[$uid][] = $card;
                }
            }
        }

        return $out;
    }
}
