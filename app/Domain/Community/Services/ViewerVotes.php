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
        $ids = array_column($cards, 'id');
        $voted = self::votedAmong($user, $ids);
        $live = self::liveCounts($ids);

        return array_map(fn (array $c) => self::overlay($c, $voted, $live), $cards);
    }

    /** @param array<string, list<array<string, mixed>>> $groups */
    public static function markGroups(array $groups, ?User $user): array
    {
        $ids = [];
        foreach ($groups as $cards) {
            array_push($ids, ...array_column($cards, 'id'));
        }
        $voted = self::votedAmong($user, $ids);
        $live = self::liveCounts($ids);

        return array_map(fn (array $cards) => array_map(fn (array $c) => self::overlay($c, $voted, $live), $cards), $groups);
    }

    /** Paginator of card arrays. */
    public static function markPaginator(AbstractPaginator $paginator, ?User $user): AbstractPaginator
    {
        $ids = array_column($paginator->items(), 'id');
        $voted = self::votedAmong($user, $ids);
        $live = self::liveCounts($ids);

        return $paginator->through(fn (array $c) => self::overlay($c, $voted, $live));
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

    /** Live votes_count for these products (cached feeds and the search index can be a little behind the database). */
    public static function liveCounts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return DB::table('products')->whereIn('id', array_unique($productIds))->pluck('votes_count', 'id')->map(fn ($c) => (int) $c)->all();
    }

    private static function overlay(array $card, array $voted, array $live): array
    {
        if (isset($live[$card['id']])) {
            $card['votes_count'] = $live[$card['id']];
        }

        return $card + ['viewer_voted' => isset($voted[$card['id']])];
    }
}
