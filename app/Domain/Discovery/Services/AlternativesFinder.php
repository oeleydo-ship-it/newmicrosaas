<?php

namespace App\Domain\Discovery\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds alternatives for a published product:
 * 1. Admin-curated overrides (`product_alternatives`) are pinned first in position order.
 * 2. Deterministic candidates share at least one category AND at least `min_overlap` tags or
 *    normalized feature titles — preventing broad-category-only false positives.
 */
final class AlternativesFinder
{
    /** @return Collection<int, Product> */
    public function for(Product $product, int $limit = 12): Collection
    {
        $limit = max(1, min($limit, 50));
        $minOverlap = max(1, (int) config('discovery.alternatives.min_overlap', 1));

        // 1. Pinned admin-curated alternatives.
        $curatedIds = DB::table('product_alternatives as pa')
            ->join('products as p', 'p.id', '=', 'pa.alternative_product_id')
            ->where('pa.product_id', $product->id)
            ->where('pa.alternative_product_id', '!=', $product->id)
            ->where('p.status', ProductStatus::Published->value)
            ->whereNull('p.deleted_at')
            ->orderBy('pa.position')
            ->orderBy('pa.id')
            ->limit($limit)
            ->pluck('pa.alternative_product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $remaining = $limit - count($curatedIds);
        $candidateIds = [];

        if ($remaining > 0) {
            $categoryIds = DB::table('product_categories')->where('product_id', $product->id)->pluck('category_id')->all();
            $tagIds = DB::table('product_tags')->where('product_id', $product->id)->pluck('tag_id')->all();
            $featureTitles = DB::table('product_features')
                ->where('product_id', $product->id)
                ->pluck('title')
                ->map(fn ($t) => mb_strtolower(trim((string) $t)))
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($categoryIds !== [] && ($tagIds !== [] || $featureTitles !== [])) {
                $exclude = array_values(array_unique(array_merge([$product->id], $curatedIds)));

                // Base pool: published products sharing at least one category with $product.
                $pool = DB::table('products as p')
                    ->join('product_categories as pc', 'pc.product_id', '=', 'p.id')
                    ->whereIn('pc.category_id', $categoryIds)
                    ->where('p.status', ProductStatus::Published->value)
                    ->whereNull('p.deleted_at')
                    ->whereNotIn('p.id', $exclude)
                    ->distinct()
                    ->pluck('p.id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                if ($pool !== []) {
                    $tagOverlaps = $tagIds !== []
                        ? DB::table('product_tags')
                            ->selectRaw('product_id, count(*)::int as cnt')
                            ->whereIn('product_id', $pool)
                            ->whereIn('tag_id', $tagIds)
                            ->groupBy('product_id')
                            ->pluck('cnt', 'product_id')
                            ->all()
                        : [];

                    $featureOverlaps = $featureTitles !== []
                        ? DB::table('product_features')
                            ->selectRaw('product_id, count(distinct lower(trim(title)))::int as cnt')
                            ->whereIn('product_id', $pool)
                            ->whereIn(DB::raw('lower(trim(title))'), $featureTitles)
                            ->groupBy('product_id')
                            ->pluck('cnt', 'product_id')
                            ->all()
                        : [];

                    $qualified = [];
                    foreach ($pool as $pid) {
                        $overlap = (int) ($tagOverlaps[$pid] ?? 0) + (int) ($featureOverlaps[$pid] ?? 0);
                        if ($overlap >= $minOverlap) {
                            $qualified[$pid] = $overlap;
                        }
                    }

                    if ($qualified !== []) {
                        $metrics = DB::table('products')
                            ->whereIn('id', array_keys($qualified))
                            ->get(['id', 'weighted_rating', 'votes_count'])
                            ->keyBy('id');

                        $sortedIds = array_keys($qualified);
                        usort($sortedIds, function (int $a, int $b) use ($qualified, $metrics): int {
                            $cmp = $qualified[$b] <=> $qualified[$a];
                            if ($cmp !== 0) {
                                return $cmp;
                            }
                            $ra = (float) ($metrics[$a]->weighted_rating ?? 0);
                            $rb = (float) ($metrics[$b]->weighted_rating ?? 0);
                            $cmp = $rb <=> $ra;
                            if ($cmp !== 0) {
                                return $cmp;
                            }
                            $cmp = ((int) ($metrics[$b]->votes_count ?? 0)) <=> ((int) ($metrics[$a]->votes_count ?? 0));

                            return $cmp !== 0 ? $cmp : ($a <=> $b);
                        });

                        $candidateIds = array_slice($sortedIds, 0, $remaining);
                    }
                }
            }
        }

        $orderedIds = array_merge($curatedIds, $candidateIds);
        if ($orderedIds === []) {
            return new Collection;
        }

        $models = Product::query()
            ->whereIn('id', $orderedIds)
            ->with(['categories:id,name,slug', 'tags:id,name,slug'])
            ->get()
            ->keyBy('id');

        $curatedLookup = array_flip($curatedIds);
        $ordered = new Collection;
        foreach ($orderedIds as $id) {
            if ($models->has($id)) {
                $m = $models->get($id);
                $m->setAttribute('is_curated_alternative', isset($curatedLookup[$id]));
                $ordered->push($m);
            }
        }

        return $ordered;
    }
}
