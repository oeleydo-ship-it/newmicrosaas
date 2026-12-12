<?php

namespace App\Domain\Community\Actions;

use Illuminate\Support\Facades\DB;

/** Recomputes products.votes_count from product_votes (source of truth). Returns the number of products corrected. */
class ReconcileVoteCounts
{
    public function handle(): int
    {
        return DB::affectingStatement(<<<'SQL'
            update products p
            set votes_count = coalesce(v.c, 0)
            from products p2
            left join (select product_id, count(*) as c from product_votes group by product_id) v on v.product_id = p2.id
            where p.id = p2.id and p.votes_count <> coalesce(v.c, 0)
            SQL);
    }
}
