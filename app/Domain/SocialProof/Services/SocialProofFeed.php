<?php

namespace App\Domain\SocialProof\Services;

use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Presenters\ProductCardPresenter;
use App\Domain\Monitoring\Models\UptimeMonitor;
use App\Domain\SocialProof\Models\SocialProofEvent;
use App\Domain\SocialProof\Models\SocialProofWidget;
use App\Support\Realtime;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Everything an embedded widget needs, in one cacheable payload: effective settings (plan-gated), the product,
 * recent activity, weekly stats, uptime status and the public Reverb connection details.
 */
class SocialProofFeed
{
    public const CACHE_SECONDS = 60;

    /** Event type => the setting/plan feature that shows it. */
    public const SOURCE_OF = [SocialProofEvent::UPVOTE => 'upvotes', SocialProofEvent::REVIEW => 'reviews', SocialProofEvent::BOOKMARK => 'bookmarks'];

    public function __construct(private readonly PlanFeatures $features, private readonly VisitorCounter $visitors) {}

    public static function forget(int $productId): void
    {
        Cache::forget("sp:feed:v1:{$productId}");
    }

    /** @return array<string, mixed>|null null when the widget is missing, disabled or its listing unpublished */
    public function forWidget(SocialProofWidget $widget): ?array
    {
        if (! $widget->enabled) {
            return null;
        }

        $data = Cache::remember("sp:feed:v1:{$widget->product_id}", self::CACHE_SECONDS, fn () => $this->build($widget));
        if ($data === null) {
            return null;
        }

        // Not cached: changes every page view.
        if ($data['settings']['sources']['live_visitors']) {
            $data['stats']['live_visitors'] = $this->visitors->current($widget->id);
        }

        return $data;
    }

    /** @return array<string, mixed>|null */
    private function build(SocialProofWidget $widget): ?array
    {
        $product = Product::query()->where('id', $widget->product_id)->where('status', 'published')
            ->first(['id', 'name', 'slug', 'tagline', 'logo_path', 'votes_count', 'rating_avg', 'reviews_count', 'owner_id', 'submitted_by']);
        if ($product === null) {
            return null;
        }

        $plan = $this->features->forSocialProof($product);
        $settings = WidgetSettings::effective((array) $widget->settings, $plan['social_proof_features'], (int) $plan['social_proof_messages_max']);

        $types = array_keys(array_filter(self::SOURCE_OF, fn ($source) => $settings['sources'][$source]));
        $events = $types === [] ? collect() : SocialProofEvent::query()
            ->where('product_id', $product->id)
            ->whereIn('type', $types)
            ->where('created_at', '>=', now()->subDays((int) $settings['lookback_days']))
            ->latest('id')
            ->limit(30)
            ->get();

        // Reviews hidden by moderation or deleted since are dropped.
        $reviewIds = $events->where('type', SocialProofEvent::REVIEW)->map(fn ($e) => (int) ($e->payload['review_id'] ?? 0))->filter()->all();
        $visible = $reviewIds === [] ? [] : DB::table('reviews')->whereIn('id', $reviewIds)->whereNull('hidden_at')->whereNull('deleted_at')->pluck('id')->all();
        $events = $events->reject(fn ($e) => $e->type === SocialProofEvent::REVIEW && ! in_array((int) ($e->payload['review_id'] ?? 0), $visible, true));

        $monitor = $settings['sources']['uptime_status'] && $plan['uptime_monitoring']
            ? UptimeMonitor::query()->where('product_id', $product->id)->where('enabled', true)->first(['status'])
            : null;

        $logo = ProductCardPresenter::logoUrl($product->logo_path);

        return [
            'key' => $widget->public_key,
            'product' => [
                'name' => (string) $product->name,
                'tagline' => (string) ($product->tagline ?? ''),
                'logo' => $logo !== null ? url($logo) : null,
                'url' => url("/products/{$product->slug}").'?ref=social-proof',
            ],
            'settings' => $settings,
            'events' => $events->map(fn (SocialProofEvent $e) => self::item($e))->values()->all(),
            'stats' => [
                'votes_week' => $settings['sources']['activity_stats']
                    ? DB::table('product_votes')->where('product_id', $product->id)->where('created_at', '>=', now()->subDays(7))->count()
                    : null,
                'votes_total' => (int) $product->votes_count,
                'rating' => $product->rating_avg !== null && (int) $product->reviews_count > 0 ? round((float) $product->rating_avg, 1) : null,
                'reviews_count' => (int) $product->reviews_count,
                'uptime' => $monitor?->status === UptimeMonitor::UP ? 'up' : null, // only good news is social proof
                'live_visitors' => null,
            ],
            'site' => (string) config('app.name', 'Directory'),
            'site_url' => url('/').'?ref=social-proof',
            'branded' => ! $plan['widget_unbranded'],
            'realtime' => $settings['realtime'] ? Realtime::clientConfig() : null,
            'endpoints' => [
                'feed' => url("/sp/{$widget->public_key}/feed.json"),
                'track' => url("/sp/{$widget->public_key}/track"),
            ],
        ];
    }

    /** "Maria Kovacs" -> "Maria K." (what reviewers already show publicly on the listing). */
    public static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = (string) ($parts[0] ?? '');
        if ($first === '') {
            return 'A user';
        }
        $last = count($parts) > 1 ? mb_substr((string) end($parts), 0, 1).'.' : '';

        return trim(mb_substr($first, 0, 20).' '.$last);
    }

    /** @return array<string, mixed> what the widget shows for one event (no user ids or emails) */
    public static function item(SocialProofEvent $e): array
    {
        $p = (array) $e->payload;

        return array_filter([
            'id' => $e->id,
            'type' => $e->type,
            'actor' => $e->type === SocialProofEvent::REVIEW ? ($p['actor'] ?? null) : null, // votes and saves stay anonymous
            'rating' => isset($p['rating']) ? (int) $p['rating'] : null,
            'text' => isset($p['text']) ? (string) $p['text'] : null,
            'at' => $e->created_at?->toIso8601String(),
        ], fn ($v) => $v !== null);
    }
}
