<?php

namespace App\Domain\Launch\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use Carbon\CarbonImmutable;

/**
 * Idempotently activates scheduled launches whose scheduled_at instant has arrived.
 * Safe to run every minute or concurrently: only rows currently in `scheduled` status are flipped.
 */
final class ActivateScheduledLaunches
{
    /** Returns the number of launches transitioned from Scheduled -> Live. */
    public function handle(?CarbonImmutable $now = null): int
    {
        $instant = ($now ?? CarbonImmutable::now())->utc();

        return Launch::query()
            ->where('status', LaunchStatus::Scheduled->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', $instant)
            ->whereHas('product', fn ($q) => $q->where('status', ProductStatus::Published->value))
            ->update([
                'status' => LaunchStatus::Live->value,
                'activated_at' => $instant,
                'updated_at' => $instant,
            ]);
    }

    /** Transitions Live launches whose ends_at instant has passed to Ended. */
    public function endExpired(?CarbonImmutable $now = null): int
    {
        $instant = ($now ?? CarbonImmutable::now())->utc();

        return Launch::query()
            ->where('status', LaunchStatus::Live->value)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $instant)
            ->update([
                'status' => LaunchStatus::Ended->value,
                'ended_at' => $instant,
                'updated_at' => $instant,
            ]);
    }
}
