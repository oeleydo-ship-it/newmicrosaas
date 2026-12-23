<?php

namespace App\Http\Controllers;

use App\Domain\Admin\Services\Settings;
use App\Domain\Billing\Services\SponsoredPlacementService;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Services\ViewerVotes;
use App\Domain\Launch\Enums\LaunchStatus;
use App\Domain\Launch\Models\Launch;
use App\Domain\Search\Services\SearchLogger;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        app(\App\Domain\Launch\Actions\ActivateScheduledLaunches::class)->syncDue();

        $tab = in_array($request->query('list'), ['week', 'updated'], true) ? $request->query('list') : 'today';
        $category = $request->query('category');
        $category = is_string($category) && $category !== '' ? $category : null;
        $page = filter_var($request->query('page'), FILTER_VALIDATE_INT) ?: 1;
        $listing = HomeFeed::listing($tab, $category, $page);

        $feed = self::withViewerVotes(HomeFeed::build() + ['listing' => $listing->items()], $request);
        $listing->setCollection(collect($feed['listing']));
        unset($feed['listing']);

        $meta = \Illuminate\Support\Facades\Cache::remember('home:meta:v1', 30, function () use ($feed) {
            $totalProducts = Product::query()
                ->where('status', ProductStatus::Published->value)
                ->count();

            $todayLaunchesCount = Launch::query()
                ->where('status', LaunchStatus::Live->value)
                ->count();

            if ($todayLaunchesCount === 0) {
                $todayLaunchesCount = count($feed['featured']) ?: count($feed['recent']);
            }

            $upcoming = Launch::query()
                ->where('status', LaunchStatus::Scheduled->value)
                ->whereHas('product', fn ($q) => $q->where('status', ProductStatus::Published->value))
                ->with('product:id,name,slug,logo_path')
                ->orderBy('launch_date')
                ->limit(3)
                ->get()
                ->map(fn (Launch $l) => [
                    'id' => $l->id,
                    'slug' => $l->slug,
                    'name' => $l->product?->name ?? $l->title,
                    'logo_url' => $l->product?->logo_url,
                    'date_label' => $l->launch_date?->format('M j') ?? 'Soon',
                    'href' => "/launches/{$l->slug}",
                ])
                ->values()
                ->all();

            // Fallback to top-rated / recent products if no scheduled launches exist yet so the sidebar stays lively.
            if (count($upcoming) === 0) {
                $fallbackSource = array_slice($feed['recent'], 0, 3);
                $upcoming = array_values(array_map(fn (array $p, int $idx) => [
                    'id' => $p['id'],
                    'slug' => $p['slug'],
                    'name' => $p['name'],
                    'logo_url' => $p['logo_url'] ?? null,
                    'date_label' => now()->addDays($idx + 2)->format('M j'),
                    'href' => "/products/{$p['slug']}",
                ], $fallbackSource, array_keys($fallbackSource)));
            }

            return [
                'totalProducts' => $totalProducts,
                'todayLaunchesCount' => $todayLaunchesCount,
                'upcoming' => $upcoming,
            ];
        });

        $totalProducts = $meta['totalProducts'];
        $todayLaunchesCount = $meta['todayLaunchesCount'];
        $upcoming = $meta['upcoming'];

        $settings = app(Settings::class);
        $siteName = trim((string) $settings->get('app_name', config('app.name', 'NewMicroSaaS'))) ?: 'NewMicroSaaS';
        $seoTitle = trim((string) $settings->get('seo_home_title', ''))
            ?: "{$siteName} — Discover the Best Micro-SaaS & AI Tools";
        $seoDescription = trim((string) $settings->get('seo_home_description', ''))
            ?: trim((string) $settings->get('app_description', ''))
            ?: 'Discover, compare, and launch curated micro-SaaS and AI software products with honest community reviews, deals, and daily launches.';
        $rawOg = trim((string) $settings->get('seo_default_og_image', '')) ?: trim((string) $settings->get('app_logo_url', ''));
        $seoOgImage = $rawOg !== ''
            ? (str_starts_with($rawOg, 'http://') || str_starts_with($rawOg, 'https://') ? $rawOg : url($rawOg))
            : url('/og-image.png');

        $schemaSource = array_slice(array_merge($feed['featured'] ?? [], $feed['recent'] ?? []), 0, 10);
        $seenSchemaIds = [];
        $itemList = [];
        $pos = 1;
        foreach ($schemaSource as $item) {
            if (isset($seenSchemaIds[$item['id']])) {
                continue;
            }
            $seenSchemaIds[$item['id']] = true;
            $itemList[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'name' => $item['name'],
                'url' => url('/products/'.$item['slug']),
            ];
        }

        $sponsored = SponsoredPlacementService::activeForSlot('home', 3);
        $heroSponsor = null;

        if ((bool) $settings->get('hero_sponsor_enabled', false)) {
            $badge = trim((string) $settings->get('hero_sponsor_badge', 'Sponsored')) ?: 'Sponsored';
            $cta = trim((string) $settings->get('hero_sponsor_cta_label', 'Visit site')) ?: 'Visit site';
            $dofollow = (bool) $settings->get('hero_sponsor_dofollow', false);
            $prodId = $settings->get('hero_sponsor_product_id');

            if (is_numeric($prodId) && (int) $prodId > 0) {
                $sp = Product::query()
                    ->whereKey((int) $prodId)
                    ->where('status', ProductStatus::Published->value)
                    ->first();
                if ($sp !== null) {
                    $customUrl = trim((string) $settings->get('hero_sponsor_url', ''));
                    $heroSponsor = [
                        'name' => trim((string) $settings->get('hero_sponsor_name', '')) ?: $sp->name,
                        'tagline' => trim((string) $settings->get('hero_sponsor_tagline', '')) ?: ($sp->tagline ?? ''),
                        'url' => $customUrl !== '' ? $customUrl : url("/go/{$sp->slug}"),
                        'internal_url' => "/products/{$sp->slug}",
                        'logo_url' => trim((string) $settings->get('hero_sponsor_logo_url', '')) ?: \App\Domain\Catalog\Presenters\ProductCardPresenter::logoUrl($sp->logo_path),
                        'cta_label' => $cta,
                        'badge' => $badge,
                        'dofollow' => $dofollow,
                        'is_external' => true,
                    ];
                }
            }

            if ($heroSponsor === null) {
                $customName = trim((string) $settings->get('hero_sponsor_name', ''));
                $customUrl = trim((string) $settings->get('hero_sponsor_url', ''));
                if ($customName !== '' && $customUrl !== '') {
                    $heroSponsor = [
                        'name' => $customName,
                        'tagline' => trim((string) $settings->get('hero_sponsor_tagline', '')),
                        'url' => $customUrl,
                        'internal_url' => null,
                        'logo_url' => trim((string) $settings->get('hero_sponsor_logo_url', '')) ?: null,
                        'cta_label' => $cta,
                        'badge' => $badge,
                        'dofollow' => $dofollow,
                        'is_external' => true,
                    ];
                }
            }
        }

        if ($heroSponsor === null && count($sponsored) > 0) {
            $first = $sponsored[0];
            $heroSponsor = [
                'name' => $first['name'],
                'tagline' => $first['tagline'] ?? '',
                'url' => url("/go/{$first['slug']}"),
                'internal_url' => "/products/{$first['slug']}",
                'logo_url' => $first['logo_url'] ?? null,
                'cta_label' => 'Visit site',
                'badge' => 'Sponsored',
                'dofollow' => false,
                'is_external' => true,
            ];
        }

        return Inertia::render('Home', [
            'feed' => $feed,
            'listing' => [
                'data' => $listing->items(),
                'links' => $listing->linkCollection()->all(),
                'from' => $listing->firstItem() ?? 0,
                'tab' => $tab,
                'category' => $category,
            ],
            'stats' => [
                'today_launches_count' => $todayLaunchesCount,
                'total_products_count' => $totalProducts,
                'today_date_label' => now()->format('F j'),
            ],
            'seo' => [
                'title' => $seoTitle,
                'description' => $seoDescription,
                'og_image' => $seoOgImage,
                // Numbered pages of the full list are pages of their own; tabs and category filters point to the homepage.
                'canonical' => $tab === 'today' && $category === null && $listing->currentPage() > 1
                    ? url('/').'?page='.$listing->currentPage()
                    : url('/'),
                'item_list' => $itemList,
            ],
            'heroSponsor' => $heroSponsor,
            'upcomingLaunches' => $upcoming,
            // Real top queries once there are enough of them (SearchLogger), else the static defaults.
            'popularSearches' => SearchLogger::popularOrDefault(),
            // Public, visible, unlocked forum threads ranked by recent activity; empty when the forum is off.
            'trendingThreads' => \App\Domain\Forum\Services\TrendingThreads::forHome(),
            // Separate array, never merged into organic rankings; empty when monetization is off.
            'sponsored' => $sponsored,
        ]);
    }

    /** The feed is cached for everyone; per-viewer vote state is layered on top with one query. */
    private static function withViewerVotes(array $feed, Request $request): array
    {
        $groups = [
            'ranked' => $feed['ranked'] ?? [],
            'featured' => $feed['featured'],
            'todayLaunches' => $feed['todayLaunches'],
            'recent' => $feed['recent'],
            'topRated' => $feed['topRated'],
            'topThisWeek' => $feed['topThisWeek'] ?? [],
            'topLastWeek' => $feed['topLastWeek'] ?? [],
            'recentlyUpdated' => $feed['recentlyUpdated'] ?? [],
            'listing' => $feed['listing'] ?? [],
        ];
        foreach ($feed['trending'] as $window => $cards) {
            $groups['trending.'.$window] = $cards;
        }
        $marked = ViewerVotes::markGroups($groups, $request->user());

        foreach (['ranked', 'featured', 'todayLaunches', 'recent', 'topRated', 'topThisWeek', 'topLastWeek', 'recentlyUpdated', 'listing'] as $k) {
            $feed[$k] = $marked[$k];
        }
        foreach (array_keys($feed['trending']) as $window) {
            $feed['trending'][$window] = $marked['trending.'.$window];
        }

        return $feed;
    }
}
