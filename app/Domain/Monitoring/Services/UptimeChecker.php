<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Events\UptimeStatusUpdated;
use App\Domain\Monitoring\Models\UptimeCheck;
use App\Domain\Monitoring\Models\UptimeMonitor;
use App\Models\User;
use App\Notifications\UptimeStatusChanged;
use App\Domain\Community\Services\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * Runs one HTTP check for a monitor through SafeFetcher (the SSRF guard: public addresses only, pinned DNS, capped
 * redirects and body), records it, and moves the monitor between up/down. The owner is notified on each transition.
 */
class UptimeChecker
{
    public function __construct(private readonly UrlProbe $probe) {}

    public function check(UptimeMonitor $monitor): UptimeCheck
    {
        $result = $this->probe->probe($monitor->url);
        $isUp = $result->isUp;
        $code = $result->statusCode;
        $error = $result->error;
        $ms = $result->responseMs;

        return DB::transaction(function () use ($monitor, $isUp, $code, $error, $ms) {
            $locked = UptimeMonitor::query()->lockForUpdate()->findOrFail($monitor->id);
            $now = now();

            $check = UptimeCheck::query()->create([
                'uptime_monitor_id' => $locked->id,
                'is_up' => $isUp,
                'status_code' => $code,
                'response_ms' => $ms,
                'error' => $error !== null ? mb_substr($error, 0, 64) : null,
                'checked_at' => $now,
            ]);

            $failures = $isUp ? 0 : $locked->consecutive_failures + 1;
            $previous = $locked->status;
            $next = $isUp ? UptimeMonitor::UP : ($failures >= UptimeMonitor::DOWN_AFTER_FAILURES ? UptimeMonitor::DOWN : $previous);

            $locked->forceFill([
                'status' => $next,
                'last_status_code' => $code,
                'last_response_ms' => $ms,
                'last_error' => $error !== null ? mb_substr($error, 0, 64) : null,
                'consecutive_failures' => $failures,
                'last_checked_at' => $now,
                'status_changed_at' => $next !== $previous ? $now : $locked->status_changed_at,
            ])->save();

            // Alert on real transitions only: unknown -> up (first check) is not news.
            $transition = ($previous === UptimeMonitor::UP && $next === UptimeMonitor::DOWN)
                || ($previous === UptimeMonitor::DOWN && $next === UptimeMonitor::UP);
            if ($transition) {
                $this->notifyOwner($locked, $next);
            }

            $userId = (int) $locked->user_id;
            $payload = ['product_id' => (int) $locked->product_id, 'status' => $next, 'response_ms' => $ms];
            DB::afterCommit(fn () => UptimeStatusUpdated::dispatch($userId, $payload));
            if ($transition) {
                // Embedded social-proof widgets show the status: drop their cached copy.
                DB::afterCommit(fn () => \App\Domain\SocialProof\Services\SocialProofFeed::forget((int) $locked->product_id));
            }

            return $check;
        });
    }

    private function notifyOwner(UptimeMonitor $monitor, string $status): void
    {
        $product = $monitor->product;
        $owner = $product?->owner_id ? User::query()->find($product->owner_id) : null;
        if ($product === null || $owner === null) {
            return;
        }

        Notifier::send(
            $owner,
            new UptimeStatusChanged($product->id, $product->name, $product->slug, $status),
            "uptime:{$monitor->id}:{$status}:".$monitor->status_changed_at?->getTimestamp(),
        );
    }
}
