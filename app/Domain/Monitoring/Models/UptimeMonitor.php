<?php

namespace App\Domain\Monitoring\Models;

use App\Domain\Catalog\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['product_id', 'user_id', 'url', 'enabled', 'interval_minutes', 'next_check_at'])]
class UptimeMonitor extends Model
{
    public const UP = 'up';

    public const DOWN = 'down';

    public const UNKNOWN = 'unknown';

    /** Failures in a row before the monitor reports DOWN (one blip is not an outage). */
    public const DOWN_AFTER_FAILURES = 2;

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_checked_at' => 'immutable_datetime',
            'next_check_at' => 'immutable_datetime',
            'status_changed_at' => 'immutable_datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checks(): HasMany
    {
        return $this->hasMany(UptimeCheck::class);
    }

    /** Percentage of successful checks since $since (null when there were none). */
    public function uptimeSince(\DateTimeInterface $since): ?float
    {
        $row = $this->checks()
            ->where('checked_at', '>=', $since)
            ->selectRaw('count(*) as total, sum(case when is_up then 1 else 0 end) as up')
            ->first();

        $total = (int) ($row->total ?? 0);

        return $total === 0 ? null : round(((int) $row->up / $total) * 100, 2);
    }
}
