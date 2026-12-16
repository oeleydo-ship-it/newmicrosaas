<?php

namespace App\Domain\Billing\Services;

use Illuminate\Support\Facades\DB;

final class Monetization
{
    public static function isEnabled(): bool
    {
        $override = DB::table('platform_settings')->where('key', 'monetization_enabled')->value('value');
        if ($override !== null && $override !== '') {
            return filter_var($override, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) config('monetization.enabled', false);
    }

    public static function formatMinor(int $amountMinor, string $currency = 'usd'): string
    {
        $symbol = match (strtolower($currency)) {
            'eur' => '€',
            'gbp' => '£',
            default => '$',
        };

        return $symbol.number_format($amountMinor / 100, 2);
    }
}
