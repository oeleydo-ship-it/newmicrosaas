<?php

namespace App\Domain\Monitoring\Services;

use App\Domain\Monitoring\Models\UptimeCheck;
use App\Domain\Monitoring\Models\UptimeMonitor;
use App\Models\User;
use App\Notifications\UptimeStatusChanged;
use App\Domain\Community\Services\Notifier;
use App\Support\Security\FetchFailedException;
use App\Support\Security\SafeFetcher;
use App\Support\Security\UnsafeUrlException;
use Illuminate\Support\Facades\DB;

/**
 * Runs one HTTP check for a monitor through SafeFetcher (the SSRF guard: public addresses only, pinned DNS, capped
 * redirects and body), records it, and moves the monitor between up/down. The owner is notified on each transition.
 */
class UptimeChecker
{
    /** A 2xx answer whose body we refuse to read (type/size) still proves the site is up. */
    private const REACHABLE_VIOLATIONS = ['bad_content_type', 'body_too_large'];

    public function __construct(private readonly SafeFetcher $fetcher) {}

    public function check(UptimeMonitor $monitor): UptimeCheck
    {
        $fetcher = $this->fetcher->withLimits(
            allowedContentTypes: ['text/html', 'application/xhtml+xml', 'text/plain', 'application/json'],
            maxBytes: 64 * 1024,
            totalTimeoutSeconds: 10,
        );

        $started = hrtime(true);
        $isUp = false;
        $code = null;
        $error = null;

        try {
            $page = $fetcher->get($monitor->url);
            $isUp = true;
            $code = $page->status;
        } catch (FetchFailedException $e) {
            $code = $e->status;
            $error = $e->reason;
        } catch (UnsafeUrlException $e) {
            if (in_array($e->reason, self::REACHABLE_VIOLATIONS, true)) {
                $isUp = true;
                $code = 200;
            } else {
                $error = 'blocked:'.$e->reason;
            }
        } catch (\Throwable) {
            $error = 'transport_error';
        }

        $ms = (int) round((hrtime(true) - $started) / 1_000_000);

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
