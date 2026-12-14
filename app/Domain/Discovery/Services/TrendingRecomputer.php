<?php

namespace App\Domain\Discovery\Services;

use App\Domain\Admin\Services\Settings;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Discovery\Data\ProductSignals;
use App\Domain\Discovery\Data\RankingWeights;
use App\Domain\Discovery\Data\TrendingWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Recomputes the stored trending scores of every Published, non-trashed product, writes changed rows in batched
 * UPDATEs and re-sends to the search index only the products whose score moved meaningfully.
 */
class TrendingRecomputer
{
    private const EPSILON = 1e-6;

    public function __construct(private readonly Settings $settings, private readonly TrendingSignalLoader $loader) {}

    /** @return array{scored: int, written: int, reindexed: int} */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $weights = RankingWeights::fromSettings($this->settings);
        $scorer = new TrendingScorer($weights);
        $since = $now->subSeconds((int) ($weights->maxLookbackHours() * 3600));
        $absDelta = (float) config('ranking.reindex.min_abs_delta');
        $relDelta = (float) config('ranking.reindex.min_rel_delta');
        $cols = array_map(fn (TrendingWindow $w) => $w->column(), TrendingWindow::cases());

        $scored = $written = $reindexed = 0;

        Product::query()->where('status', ProductStatus::Published->value)->whereNull('deleted_at')
            ->select(['id', 'published_at', 'weighted_rating', 'reviews_count', ...$cols])
            ->chunkById((int) config('ranking.chunk'), function ($products) use (&$scored, &$written, &$reindexed, $scorer, $since, $now, $absDelta, $relDelta, $cols) {
                $ids = $products->pluck('id')->map(fn ($i) => (int) $i)->all();
                $votes = $this->loader->votes($ids, $since);
                $reviews = $this->loader->reviews($ids, $since);

                $updates = [];
                $reindexIds = [];
                foreach ($products as $p) {
                    $signals = new ProductSignals(
                        $p->published_at ? CarbonImmutable::instance($p->published_at) : null,
                        $p->weighted_rating !== null ? (float) $p->weighted_rating : null,
                        (int) $p->reviews_count,
                        $votes[$p->id]['valid'] ?? [],
                        $votes[$p->id]['flagged'] ?? [],
                        $reviews[$p->id] ?? [],
                    );
                    $new = array_values($scorer->scoreAll($signals, $now));
                    $old = array_map(fn ($c) => (float) $p->getRawOriginal($c), $cols);

                    $changed = $meaningful = false;
                    foreach ($new as $i => $n) {
                        $diff = abs($n - $old[$i]);
                        $changed = $changed || $diff > self::EPSILON;
                        $meaningful = $meaningful || $diff > max($absDelta, $relDelta * max($n, $old[$i]));
                    }
                    if ($changed) {
                        $updates[$p->id] = $new;
                    }
                    if ($meaningful) {
                        $reindexIds[] = $p->id;
                    }
                }

                $scored += count($ids);
                $written += $this->write($updates, $cols, $now);

                if ($reindexIds !== []) {
                    Product::query()->whereKey($reindexIds)->get()->searchable();
                    $reindexed += count($reindexIds);
                }
            });

        return ['scored' => $scored, 'written' => $written, 'reindexed' => $reindexed];
    }

    /**
     * @param  array<int, list<float>>  $updates  product id => scores in TrendingWindow order
     * @param  list<string>  $cols
     */
    private function write(array $updates, array $cols, CarbonImmutable $now): int
    {
        if ($updates === []) {
            return 0;
        }
        $rows = implode(',', array_fill(0, count($updates), '(?::bigint, ?::float8, ?::float8, ?::float8, ?::float8)'));
        $bindings = [];
        foreach ($updates as $id => $scores) {
            array_push($bindings, $id, ...$scores);
        }
        $sets = implode(', ', array_map(fn ($c, $i) => "$c = v.s$i", $cols, array_keys($cols)));

        return DB::update(
            "update products set $sets, trending_scored_at = ? from (values $rows) as v(id, s0, s1, s2, s3) where products.id = v.id",
            [$now, ...$bindings],
        );
    }
}
