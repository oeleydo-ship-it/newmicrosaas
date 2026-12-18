<?php

namespace App\Console\Commands;

use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Monitoring\Jobs\CheckUptime;
use App\Domain\Monitoring\Models\UptimeCheck;
use App\Domain\Monitoring\Models\UptimeMonitor;
use Illuminate\Console\Command;

/**
 * Queues a check for every due monitor (scheduled every minute). A monitor whose owner's plan no longer includes
 * uptime monitoring (or whose product is not published) is skipped and looked at again an hour later.
 */
class DispatchUptimeChecksCommand extends Command
{
    protected $signature = 'uptime:dispatch {--limit=500 : Most monitors queued per run} {--prune : Also delete checks older than the retention window}';

    protected $description = 'Queue uptime checks for due monitors (plan-gated) and optionally prune old check history';

    public const RETENTION_DAYS = 90;

    public function handle(PlanFeatures $features): int
    {
        if ($this->option('prune')) {
            $deleted = UptimeCheck::query()->where('checked_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();
            $this->info("Pruned {$deleted} uptime check(s).");

            return self::SUCCESS;
        }

        $now = now();
        $queued = 0;

        UptimeMonitor::query()
            ->with('product:id,owner_id,status')
            ->where('enabled', true)
            ->where(fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', $now))
            ->orderByRaw('next_check_at asc nulls first')
            ->limit(max(1, (int) $this->option('limit')))
            ->get()
            ->each(function (UptimeMonitor $monitor) use ($features, $now, &$queued) {
                $product = $monitor->product;
                $plan = $product ? $features->forProduct($product) : null;
                $status = $product?->status instanceof \BackedEnum ? $product->status->value : $product?->status;

                if ($plan === null || ! $plan['uptime_monitoring'] || $status !== ProductStatus::Published->value) {
                    $monitor->forceFill(['next_check_at' => $now->copy()->addHour()])->save();

                    return;
                }

                $interval = max(1, (int) ($plan['uptime_interval_minutes'] ?? $monitor->interval_minutes));
                $monitor->forceFill(['interval_minutes' => $interval, 'next_check_at' => $now->copy()->addMinutes($interval)])->save();

                CheckUptime::dispatch($monitor->id);
                $queued++;
            });

        if ($queued > 0) {
            $this->info("Queued {$queued} uptime check(s).");
        }

        return self::SUCCESS;
    }
}
