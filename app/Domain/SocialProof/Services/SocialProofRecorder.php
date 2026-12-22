<?php

namespace App\Domain\SocialProof\Services;

use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Catalog\Models\Product;
use App\Domain\SocialProof\Events\SocialProofActivity;
use App\Domain\SocialProof\Models\SocialProofEvent;
use App\Domain\SocialProof\Models\SocialProofWidget;
use Illuminate\Support\Facades\DB;

/**
 * Records upvotes, saves and good reviews for products that have a social-proof widget, and pushes them to the
 * embedded widgets in real time. Products without a widget record nothing. Never throws into the caller: social
 * proof is a side effect and must not break voting or reviewing.
 */
class SocialProofRecorder
{
    public function __construct(private readonly PlanFeatures $features) {}

    /** @param array<string, mixed> $payload */
    public function record(int $productId, string $type, array $payload = []): void
    {
        try {
            $widget = SocialProofWidget::query()->where('product_id', $productId)->where('enabled', true)->first();
            if ($widget === null) {
                return;
            }

            $event = SocialProofEvent::query()->create(['product_id' => $productId, 'type' => $type, 'payload' => $payload, 'created_at' => now()]);

            DB::afterCommit(function () use ($widget, $event, $productId) {
                SocialProofFeed::forget($productId);

                $product = Product::query()->find($productId);
                if ($product === null) {
                    return;
                }
                $plan = $this->features->forSocialProof($product);
                $settings = WidgetSettings::effective((array) $widget->settings, $plan['social_proof_features'], (int) $plan['social_proof_messages_max']);
                $source = SocialProofFeed::SOURCE_OF[$event->type] ?? null;
                if (! $settings['realtime'] || $source === null || ! $settings['sources'][$source]) {
                    return;
                }

                SocialProofActivity::dispatch($widget->public_key, SocialProofFeed::item($event));
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
