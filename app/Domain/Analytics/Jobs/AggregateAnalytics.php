<?php

namespace App\Domain\Analytics\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Idempotently aggregates raw analytics_events for a UTC calendar day into analytics_daily_aggregates.
 */
class AggregateAnalytics implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly ?string $utcDate = null) {}

    public function handle(): int
    {
        $date = $this->utcDate !== null
            ? CarbonImmutable::createFromFormat('!Y-m-d', $this->utcDate, 'UTC')
            : CarbonImmutable::now('UTC')->subDay()->startOfDay();

        $dateStr = $date->toDateString();
        $start = $date->startOfDay();
        $end = $date->addDay()->startOfDay();

        $rows = DB::table('analytics_events')
            ->selectRaw("product_id,
                count(*) filter (where event_type = 'page_view')::int as views,
                count(distinct visitor_hash) filter (where event_type = 'page_view')::int as unique_visitors,
                count(*) filter (where event_type = 'outbound_click')::int as outbound_clicks")
            ->where('occurred_at', '>=', $start)
            ->where('occurred_at', '<', $end)
            ->groupBy('product_id')
            ->get();

        if ($rows->isEmpty()) {
            return 0;
        }

        $now = now();
        $payload = $rows->map(fn ($r) => [
            'product_id' => (int) $r->product_id,
            'date' => $dateStr,
            'views' => (int) $r->views,
            'unique_visitors' => (int) $r->unique_visitors,
            'outbound_clicks' => (int) $r->outbound_clicks,
            'updated_at' => $now,
        ])->all();

        DB::table('analytics_daily_aggregates')->upsert(
            $payload,
            ['product_id', 'date'],
            ['views', 'unique_visitors', 'outbound_clicks', 'updated_at'],
        );

        return count($payload);
    }
}
