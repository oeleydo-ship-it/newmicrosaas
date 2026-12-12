<?php

namespace App\Domain\Community\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Bayesian average used to rank products by rating: (m*C + n*avg) / (m + n).
 *
 * C is the global mean over all visible reviews of published products (config default when there are none),
 * m the prior weight (config, default 5). With n = 0 the result is C, so there is never a division by zero, and a
 * single five-star review cannot outrank a product with many good ratings.
 */
class RatingCalculator
{
    private const CACHE_KEY = 'community:reviews:global_mean';

    public static function bayesian(float $avg, int $n, float $globalMean, ?int $m = null): float
    {
        $m ??= self::priorWeight();
        if ($n <= 0) {
            return $globalMean;
        }

        return ($m * $globalMean + $n * $avg) / ($m + $n);
    }

    public static function priorWeight(): int
    {
        return max(0, (int) config('community.reviews.prior_weight', 5));
    }

    /** @param bool $fresh recompute (and re-cache); the recalc path does this, readers use the short-lived cache */
    public static function globalMean(bool $fresh = false): float
    {
        $compute = function (): float {
            $avg = DB::table('reviews')
                ->join('products', 'products.id', '=', 'reviews.product_id')
                ->whereNull('reviews.deleted_at')->whereNull('reviews.hidden_at')
                ->whereNull('products.deleted_at')->where('products.status', 'published')
                ->avg('reviews.rating');

            return $avg === null ? (float) config('community.reviews.default_mean', 3.0) : (float) $avg;
        };

        if ($fresh) {
            $value = $compute();
            Cache::put(self::CACHE_KEY, $value, (int) config('community.reviews.global_mean_ttl', 300));

            return $value;
        }

        return (float) Cache::remember(self::CACHE_KEY, (int) config('community.reviews.global_mean_ttl', 300), $compute);
    }
}
