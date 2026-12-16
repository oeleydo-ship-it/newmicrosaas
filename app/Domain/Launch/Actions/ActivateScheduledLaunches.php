<?php

namespace App\Domain\Launch\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Launch\Services\LaunchSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Idempotently activates scheduled launches whose scheduled_at instant (or launch_date) has arrived.
 * Safe to run every minute, from a request throttle, or concurrently: only `scheduled` rows flip to `live`.
 */
final class ActivateScheduledLaunches
{
    /** Returns the number of launches transitioned from Scheduled -> Live. */
    public function handle(?CarbonImmutable $now = null): int
    {
        $instant = ($now ?? CarbonImmutable::now())->utc();
        $today = LaunchSettings::today($now)->toDateString();

        return Launch::query()
            ->where('status', LaunchStatus::Scheduled->value)
            ->where(function ($q) use ($instant, $today) {
                $q->where(function ($sub) use ($instant) {
                    $sub->whereNotNull('scheduled_at')->where('scheduled_at', '<=', $instant);
                })->orWhere(function ($sub) use ($today) {
                    $sub->whereNull('scheduled_at')->whereDate('launch_date', '<=', $today);
                });
            })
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

    /**
     * Runs both activation and expiration, throttled to once per 30 seconds by default so
     * launches still go live automatically on their selected date even without a cron daemon.
     *
     * @return array{activated: int, ended: int}
     */
    public function syncDue(?CarbonImmutable $now = null, bool $force = false): array
    {
        if (! $force && ! Cache::add('launches:auto_sync_lock', 1, 30)) {
            return ['activated' => 0, 'ended' => 0];
        }

        return [
            'activated' => $this->handle($now),
            'ended' => $this->endExpired($now),
        ];
    }
}
