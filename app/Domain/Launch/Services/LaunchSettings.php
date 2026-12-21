<?php

namespace App\Domain\Launch\Services;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/**
 * Resolves launch scheduling settings from platform_settings with config/launch.php fallbacks.
 */
final class LaunchSettings
{
    public static function timezone(): string
    {
        $configured = DB::table('platform_settings')->where('key', 'launch_timezone')->value('value');
        if (is_string($configured) && $configured !== '' && in_array($configured, DateTimeZone::listIdentifiers(), true)) {
            return $configured;
        }

        $fallback = (string) config('launch.timezone', 'America/Los_Angeles');

        return in_array($fallback, DateTimeZone::listIdentifiers(), true) ? $fallback : 'UTC';
    }

    public static function requireApproval(): bool
    {
        $configured = DB::table('platform_settings')->where('key', 'launch_require_approval')->value('value');
        if ($configured !== null && $configured !== '') {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) config('launch.require_approval', false);
    }

    /** Today's start-of-day in the configured launch timezone. */
    public static function today(?CarbonImmutable $now = null): CarbonImmutable
    {
        $tz = self::timezone();

        return ($now ?? CarbonImmutable::now())->setTimezone($tz)->startOfDay();
    }

    /**
     * Exact UTC [start, end) instants for a local calendar date in the launch timezone.
     * Uses local calendar day arithmetic so 23-hour and 25-hour DST days map accurately.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function dayBounds(CarbonImmutable|string $localDate, ?string $timezone = null): array
    {
        $tz = $timezone ?? self::timezone();
        $dateString = $localDate instanceof CarbonImmutable ? $localDate->setTimezone($tz)->toDateString() : $localDate;
        $startLocal = CarbonImmutable::createFromFormat('Y-m-d', $dateString, $tz)->startOfDay();
        $endLocal = $startLocal->addDay()->startOfDay();

        return [$startLocal->utc(), $endLocal->utc()];
    }

    /**
     * Exact UTC [start, end) instants for a local calendar date + optional HH:MM time.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function boundsForDateTime(string $localDate, ?string $localTime = null, ?string $timezone = null): array
    {
        $tz = $timezone ?? self::timezone();
        $time = is_string($localTime) && preg_match('/^\d{2}:\d{2}$/', trim($localTime)) ? trim($localTime) : '00:00';
        $startLocal = CarbonImmutable::createFromFormat('Y-m-d H:i', $localDate.' '.$time, $tz);
        if ($startLocal === false) {
            return self::dayBounds($localDate, $tz);
        }
        $endLocal = $startLocal->addDay(); // the same clock time on the next day, so DST days last 23 or 25 hours

        return [$startLocal->utc(), $endLocal->utc()];
    }
}
