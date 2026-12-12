<?php

namespace App\Domain\Community\Actions;

use App\Domain\Community\Jobs\ReindexProductVotes;
use Illuminate\Support\Facades\DB;

/** Recomputes products.votes_count from product_votes (source of truth), reindexes the corrected products, returns how many. */
class ReconcileVoteCounts
{
    public function handle(): int
    {
        $ids = DB::select(<<<'SQL'
            update products p
            set votes_count = coalesce(v.c, 0)
            from products p2
            left join (select product_id, count(*) as c from product_votes group by product_id) v on v.product_id = p2.id
            where p.id = p2.id and p.votes_count <> coalesce(v.c, 0)
            returning p.id
            SQL);

        foreach ($ids as $row) {
            ReindexProductVotes::schedule((int) $row->id);
        }

        return count($ids);
    }
}
