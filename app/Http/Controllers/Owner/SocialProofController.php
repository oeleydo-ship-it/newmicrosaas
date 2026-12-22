<?php

namespace App\Http\Controllers\Owner;

use App\Domain\Billing\Services\Monetization;
use App\Domain\Billing\Services\PlanFeatures;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\SocialProof\Features;
use App\Domain\SocialProof\Models\SocialProofEvent;
use App\Domain\SocialProof\Models\SocialProofWidget;
use App\Domain\SocialProof\Services\SocialProofFeed;
use App\Domain\SocialProof\Services\WidgetSettings;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Owner\Concerns\OwnsProducts;
use App\Models\User;
use App\Support\Realtime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Owner -> Social proof: set up the popup widget per listing, get the embed code, see its numbers. */
class SocialProofController extends Controller
{
    use OwnsProducts;

    public function __construct(private readonly PlanFeatures $features) {}

    public function index(Request $request): Response
    {
        $products = $this->manageableProducts($request->user());
        $widgets = SocialProofWidget::query()->whereIn('product_id', $products->pluck('id'))->get()->keyBy('product_id');

        return Inertia::render('Owner/SocialProof', [
            'products' => $products->map(function (Product $p) use ($widgets) {
                $plan = $this->features->forSocialProof($p);
                /** @var SocialProofWidget|null $w */
                $w = $widgets->get($p->id);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'slug' => $p->slug,
                    'allowed_features' => $plan['social_proof_features'],
                    'messages_max' => (int) $plan['social_proof_messages_max'],
                    'unbranded' => (bool) $plan['widget_unbranded'],
                    'plan' => $plan['plan'],
                    'widget' => $w ? [
                        'enabled' => $w->enabled,
                        'public_key' => $w->public_key,
                        'settings' => array_replace_recursive(WidgetSettings::defaults(), (array) $w->settings),
                        'script_url' => url("/sp/{$w->public_key}.js"),
                        'preview_url' => url("/sp/{$w->public_key}.js").'?v='.$w->updated_at?->getTimestamp(),
                        'stats' => $this->stats($w),
                        'recent' => SocialProofEvent::query()->where('product_id', $p->id)->latest('id')->limit(8)->get()
                            ->map(fn (SocialProofEvent $e) => SocialProofFeed::item($e))->values()->all(),
                    ] : null,
                ];
            })->values()->all(),
            'feature_catalog' => Features::ALL,
            'defaults' => WidgetSettings::defaults(),
            'realtime_available' => Realtime::enabled(),
            'billing_url' => '/dashboard/billing',
            'monetization_enabled' => Monetization::isEnabled(),
        ]);
    }

    public function enable(Request $request, Product $product): RedirectResponse
    {
        $this->assertManages($request->user(), $product);
        if (! $this->isPublished($product)) {
            return back()->withErrors(['social_proof' => 'Social proof is available once the listing is published.']);
        }

        $widget = SocialProofWidget::query()->firstOrNew(['product_id' => $product->id]);
        $widget->fill([
            'user_id' => $widget->user_id ?? $request->user()->id,
            'public_key' => $widget->public_key ?? SocialProofWidget::newKey(),
            'enabled' => true,
            'settings' => $widget->settings ?? WidgetSettings::defaults(),
        ])->save();
        SocialProofFeed::forget($product->id);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Social proof is on. Copy the embed code onto your site.', 'variant' => 'success']);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->assertManages($request->user(), $product);
        $widget = SocialProofWidget::query()->where('product_id', $product->id)->firstOrFail();
        $plan = $this->features->forSocialProof($product);

        $data = $request->validate([
            'sources' => ['required', 'array'],
            'sources.*' => ['boolean'],
            'realtime' => ['boolean'],
            'position' => ['required', Rule::in(WidgetSettings::POSITIONS)],
            'theme' => ['required', Rule::in(WidgetSettings::THEMES)],
            'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'timing' => ['required', 'array'],
            'timing.initial_delay' => ['required', 'integer', 'between:0,120'],
            'timing.display' => ['required', 'integer', 'between:2,30'],
            'timing.gap' => ['required', 'integer', 'between:2,300'],
            'timing.max_per_visit' => ['required', 'integer', 'between:1,100'],
            'timing.loop' => ['boolean'],
            'show_on_mobile' => ['boolean'],
            'allow_dismiss' => ['boolean'],
            'include_paths' => ['array', 'max:20'],
            'include_paths.*' => ['string', 'max:200', 'starts_with:/'],
            'exclude_paths' => ['array', 'max:20'],
            'exclude_paths.*' => ['string', 'max:200', 'starts_with:/'],
            'allowed_domains' => ['array', 'max:10'],
            'allowed_domains.*' => ['string', 'max:253'],
            'messages' => ['array', 'max:'.max(0, (int) $plan['social_proof_messages_max'])],
            'messages.*.text' => ['required', 'string', 'max:140'],
            'messages.*.url' => ['nullable', 'url:http,https', 'max:2048'],
            'lookback_days' => ['required', 'integer', 'between:1,30'],
        ], [
            'messages.max' => 'Your plan includes up to :max custom messages.',
        ]);

        $widget->forceFill(['settings' => WidgetSettings::sanitize($data, (int) $plan['social_proof_messages_max'])])->save();
        SocialProofFeed::forget($product->id);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Saved. Your site shows the new settings within a minute.', 'variant' => 'success']);
    }

    public function disable(Request $request, Product $product): RedirectResponse
    {
        $this->assertManages($request->user(), $product);
        SocialProofWidget::query()->where('product_id', $product->id)->update(['enabled' => false, 'updated_at' => now()]);
        SocialProofFeed::forget($product->id);

        return back()->with('toast', ['id' => uniqid('t', true), 'message' => 'Social proof paused. The embed shows nothing until you switch it back on.', 'variant' => 'success']);
    }

    /**
     * Published products the user owns, plus those they submitted that no verified owner has claimed yet
     * (approval leaves owner_id empty; only a claim sets it).
     *
     * @return Collection<int, Product>
     */
    private function manageableProducts(User $user): Collection
    {
        $submitted = Product::query()
            ->whereNull('owner_id')
            ->where('submitted_by', $user->id)
            ->where('status', ProductStatus::Published->value)
            ->get(['id', 'name', 'slug', 'website_url', 'status', 'owner_id', 'submitted_by', 'logo_path', 'updated_at']);

        return $this->ownedProducts($user, publishedOnly: true)->concat($submitted)->unique('id')
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    private function assertManages(User $user, Product $product): void
    {
        if ($product->owner_id === null && $product->submitted_by === $user->id) {
            return;
        }

        $this->assertOwns($user, $product);
    }

    /** @return array{totals: array{views: int, impressions: int, clicks: int, ctr: float|null}, days: list<array{day: string, views: int, impressions: int, clicks: int}>} */
    private function stats(SocialProofWidget $w): array
    {
        $rows = DB::table('social_proof_daily_stats')->where('widget_id', $w->id)->where('day', '>=', now()->subDays(29)->toDateString())
            ->orderBy('day')->get(['day', 'views', 'impressions', 'clicks']);
        $byDay = $rows->keyBy(fn ($r) => (string) $r->day);
        $days = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $r = $byDay->get($d);
            $days[] = ['day' => $d, 'views' => (int) ($r->views ?? 0), 'impressions' => (int) ($r->impressions ?? 0), 'clicks' => (int) ($r->clicks ?? 0)];
        }
        $imp = (int) $rows->sum('impressions');
        $clicks = (int) $rows->sum('clicks');

        return [
            'totals' => ['views' => (int) $rows->sum('views'), 'impressions' => $imp, 'clicks' => $clicks, 'ctr' => $imp > 0 ? round($clicks / $imp * 100, 1) : null],
            'days' => $days,
        ];
    }
}
