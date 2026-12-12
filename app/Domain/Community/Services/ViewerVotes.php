<?php

namespace App\Domain\Community\Services;

use App\Models\User;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Facades\DB;

/** Adds `viewer_voted` to product cards (one query per page; the cached home feed stays user-agnostic). */
class ViewerVotes
{
    /**
     * @param  list<array<string, mixed>>  $cards
     * @return list<array<string, mixed>>
     */
    public static function mark(array $cards, ?User $user): array
    {
        $voted = self::votedAmong($user, array_column($cards, 'id'));

        return array_map(fn (array $c) => $c + ['viewer_voted' => isset($voted[$c['id']])], $cards);
    }

    /** @param array<string, list<array<string, mixed>>> $groups */
    public static function markGroups(array $groups, ?User $user): array
    {
        $ids = [];
        foreach ($groups as $cards) {
            array_push($ids, ...array_column($cards, 'id'));
        }
        $voted = self::votedAmong($user, $ids);

        return array_map(fn (array $cards) => array_map(fn (array $c) => $c + ['viewer_voted' => isset($voted[$c['id']])], $cards), $groups);
    }

    /** Paginator of card arrays. */
    public static function markPaginator(AbstractPaginator $paginator, ?User $user): AbstractPaginator
    {
        $voted = self::votedAmong($user, array_column($paginator->items(), 'id'));

        return $paginator->through(fn (array $c) => $c + ['viewer_voted' => isset($voted[$c['id']])]);
    }

    /** @return array<int, true> product id => true */
    public static function votedAmong(?User $user, array $productIds): array
    {
        if (! $user || $productIds === []) {
            return [];
        }

        return DB::table('product_votes')->where('user_id', $user->getKey())->whereIn('product_id', array_unique($productIds))
            ->pluck('product_id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }
}
