<?php

namespace App\Domain\Analytics\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Deletes raw analytics_events older than the configured retention window (platform_settings `analytics_retention_days`, default 90).
 */
final class PruneAnalytics
{
    public const DEFAULT_RETENTION_DAYS = 90;

    public static function retentionDays(): int
    {
        $raw = DB::table('platform_settings')->where('key', 'analytics_retention_days')->value('value');
        if ($raw !== null && is_numeric($raw)) {
            return max(7, min(730, (int) $raw));
        }

        return self::DEFAULT_RETENTION_DAYS;
    }

    public function handle(?CarbonImmutable $now = null): int
    {
        $cutoff = ($now ?? CarbonImmutable::now('UTC'))->utc()->subDays(self::retentionDays());

        return DB::table('analytics_events')->where('occurred_at', '<', $cutoff)->delete();
    }
}
