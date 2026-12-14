<?php

namespace App\Domain\Analytics\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Produces a daily-rotating HMAC-SHA256 visitor identifier so analytics_events never stores raw IPs or user-agents.
 */
final class VisitorHasher
{
    public static function hash(string $ip, string $userAgent, ?CarbonImmutable $when = null): string
    {
        $day = ($when ?? CarbonImmutable::now())->utc()->toDateString();

        return hash_hmac('sha256', "{$ip}|{$userAgent}|{$day}", (string) config('app.key'));
    }

    public static function fromRequest(Request $request, ?CarbonImmutable $when = null): string
    {
        return self::hash((string) ($request->ip() ?? ''), (string) ($request->userAgent() ?? ''), $when);
    }
}
