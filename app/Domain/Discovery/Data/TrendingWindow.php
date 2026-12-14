<?php

namespace App\Domain\Discovery\Data;

enum TrendingWindow: string
{
    case Today = 'today';
    case Week = 'week';
    case Month = 'month';
    case All = 'all';

    /** products.* column holding this window's stored score. */
    public function column(): string
    {
        return 'trending_score_'.$this->value;
    }

    public static function fromConfig(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::tryFrom((string) config('ranking.default_window')) ?? self::Week;
    }
}
