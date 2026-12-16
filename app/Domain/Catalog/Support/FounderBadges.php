<?php

namespace App\Domain\Catalog\Support;

/**
 * Shared founder feedback & status badges selectable on product listings and forum threads.
 */
final class FounderBadges
{
    public const ALL = [
        'beta_testers' => 'Looking for Beta Testers',
        'roast_landing' => 'Roast My Landing Page',
        'open_affiliates' => 'Open to Affiliates',
        'open_acquisition' => 'Open to Acquisition Offers',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /** @return list<array{key: string, label: string}> */
    public static function options(): array
    {
        $out = [];
        foreach (self::ALL as $key => $label) {
            $out[] = ['key' => $key, 'label' => $label];
        }

        return $out;
    }

    /**
     * Filters any raw array down to valid, unique badge keys.
     *
     * @param  array<mixed>  $raw
     * @return list<string>
     */
    public static function normalize(array $raw): array
    {
        $valid = self::keys();

        return array_values(array_unique(array_filter(
            array_map('strval', $raw),
            static fn (string $k): bool => in_array($k, $valid, true)
        )));
    }
}
