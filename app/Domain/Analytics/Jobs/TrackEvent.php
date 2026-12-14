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
 * Queued, PII-free analytics event recorder.
 */
class TrackEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const PAGE_VIEW = 'page_view';

    public const OUTBOUND_CLICK = 'outbound_click';

    public function __construct(
        public readonly int $productId,
        public readonly string $eventType,
        public readonly string $visitorHash,
        public readonly string $occurredAtIso,
    ) {}

    public function handle(): void
    {
        if (! in_array($this->eventType, [self::PAGE_VIEW, self::OUTBOUND_CLICK], true)) {
            return;
        }

        DB::table('analytics_events')->insert([
            'product_id' => $this->productId,
            'event_type' => $this->eventType,
            'visitor_hash' => $this->visitorHash,
            'occurred_at' => CarbonImmutable::parse($this->occurredAtIso)->utc(),
        ]);
    }
}
