<?php

namespace App\Domain\Search\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** search_logs access: write, popular (global, cached) and recent (per user). No IP is ever stored. */
class SearchLogger
{
    public const MIN_LENGTH = 2;

    public const POPULAR_KEY = 'search:popular:v1';

    public const POPULAR_TTL = 600;

    public const POPULAR_MIN_DISTINCT = 5;

    public const POPULAR_LIMIT = 8;

    public const RECENT_LIMIT = 8;

    public const DEFAULT_POPULAR = ['AI writing', 'Project management', 'Design tools', 'Analytics', 'Developer tools'];

    public static function normalize(string $q): string
    {
        return mb_strtolower(mb_substr(trim(preg_replace('/\s+/u', ' ', $q) ?? ''), 0, 100));
    }

    public static function log(?int $userId, string $query, int $resultsCount): void
    {
        $normalized = self::normalize($query);
        if (mb_strlen($normalized) < self::MIN_LENGTH) {
            return;
        }

        DB::table('search_logs')->insert([
            'user_id' => $userId,
            'query_normalized' => $normalized,
            'results_count' => max(0, $resultsCount),
            'created_at' => now(),
        ]);
    }

    /**
     * Top queries of the last 30 days that returned results. Empty unless there are at least
     * POPULAR_MIN_DISTINCT distinct terms (callers then keep their static defaults).
     *
     * @return list<string>
     */
    public static function popular(): array
    {
        return Cache::remember(self::POPULAR_KEY, self::POPULAR_TTL, function () {
            $terms = DB::table('search_logs')
                ->where('created_at', '>=', now()->subDays(30))
                ->where('results_count', '>', 0)
                ->groupBy('query_normalized')
                ->orderByRaw('count(*) desc')
                ->orderBy('query_normalized')
                ->limit(self::POPULAR_LIMIT)
                ->pluck('query_normalized')
                ->all();

            return count($terms) >= self::POPULAR_MIN_DISTINCT ? $terms : [];
        });
    }

    /** @return list<string> */
    public static function popularOrDefault(): array
    {
        return self::popular() ?: self::DEFAULT_POPULAR;
    }

    /** @return list<string> last distinct searches of one user, newest first */
    public static function recent(int $userId): array
    {
        return DB::table('search_logs')
            ->where('user_id', $userId)
            ->groupBy('query_normalized')
            ->orderByRaw('max(created_at) desc')
            ->orderByRaw('max(id) desc')
            ->limit(self::RECENT_LIMIT)
            ->pluck('query_normalized')
            ->all();
    }

    /** Detaches the user's history from them (rows stay as anonymous aggregate for popular searches). */
    public static function clearRecent(int $userId): void
    {
        DB::table('search_logs')->where('user_id', $userId)->update(['user_id' => null]);
    }
}
