<?php

namespace App\Domain\Discovery\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Loads vote/review activity for a batch of products as bucketed counts (2 queries for the whole batch). */
class TrendingSignalLoader
{
    /**
     * Unique votes (product_votes is unique per user+product), bucketed by hour. Votes from accounts with an
     * unresolved abuse flag (abuse_flags.resolved_at is null) are returned separately.
     *
     * @param  list<int>  $productIds
     * @return array<int, array{valid: array<int,int>, flagged: array<int,int>}>
     */
    public function votes(array $productIds, CarbonImmutable $since): array
    {
        if ($productIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($productIds), '?'));
        $rows = DB::select(<<<SQL
            select v.product_id,
                   extract(epoch from date_trunc('hour', v.created_at))::bigint as bucket,
                   exists (select 1 from abuse_flags f where f.user_id = v.user_id and f.resolved_at is null) as flagged,
                   count(*) as n
            from product_votes v
            where v.product_id in ($in) and v.created_at >= ?
            group by v.product_id, bucket, flagged
            SQL, [...$productIds, $since]);

        $out = [];
        foreach ($rows as $r) {
            $key = $r->flagged ? 'flagged' : 'valid';
            $out[(int) $r->product_id][$key][(int) $r->bucket] = ($out[(int) $r->product_id][$key][(int) $r->bucket] ?? 0) + (int) $r->n;
        }

        return $out;
    }

    /**
     * Visible reviews only (not hidden, not soft-deleted), bucketed by hour.
     *
     * @param  list<int>  $productIds
     * @return array<int, array<int,int>>
     */
    public function reviews(array $productIds, CarbonImmutable $since): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = DB::table('reviews')
            ->selectRaw("product_id, extract(epoch from date_trunc('hour', created_at))::bigint as bucket, count(*) as n")
            ->whereIn('product_id', $productIds)
            ->whereNull('hidden_at')->whereNull('deleted_at')
            ->where('created_at', '>=', $since)
            ->groupBy('product_id', 'bucket')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->product_id][(int) $r->bucket] = (int) $r->n;
        }

        return $out;
    }
}
