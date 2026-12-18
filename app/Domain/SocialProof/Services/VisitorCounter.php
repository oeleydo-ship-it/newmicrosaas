<?php

namespace App\Domain\SocialProof\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Approximate "people on the site right now": page views reported by the widget (once per tab per page) in the last
 * five minutes, kept in one-minute cache buckets. No visitor ids or IPs are stored.
 */
class VisitorCounter
{
    private const WINDOW_MINUTES = 5;

    public function hit(int $widgetId): void
    {
        $key = $this->bucket($widgetId, (int) floor(time() / 60));
        Cache::add($key, 0, now()->addMinutes(self::WINDOW_MINUTES + 1));
        Cache::increment($key);
    }

    public function current(int $widgetId): int
    {
        $now = (int) floor(time() / 60);
        $total = 0;
        for ($i = 0; $i < self::WINDOW_MINUTES; $i++) {
            $total += (int) Cache::get($this->bucket($widgetId, $now - $i), 0);
        }

        return $total;
    }

    private function bucket(int $widgetId, int $minute): string
    {
        return "sp:live:{$widgetId}:{$minute}";
    }
}
