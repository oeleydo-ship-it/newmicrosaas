<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Community\Services\ViewerVotes;
use Illuminate\Http\Request;
use App\Domain\Search\Services\SearchLogger;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('Home', [
            'feed' => self::withViewerVotes(HomeFeed::build(), $request),
            // Real top queries once there are enough of them (SearchLogger), else the static defaults.
            'popularSearches' => SearchLogger::popularOrDefault(),
            // Separate array, never merged into organic rankings; empty when monetization is off.
            'sponsored' => \App\Domain\Billing\Services\SponsoredPlacementService::activeForSlot('home', 3),
        ]);
    }

    /** The feed is cached for everyone; per-viewer vote state is layered on top with one query. */
    private static function withViewerVotes(array $feed, Request $request): array
    {
        $groups = ['featured' => $feed['featured'], 'todayLaunches' => $feed['todayLaunches'], 'recent' => $feed['recent'], 'topRated' => $feed['topRated']];
        foreach ($feed['trending'] as $window => $cards) {
            $groups['trending.'.$window] = $cards;
        }
        $marked = ViewerVotes::markGroups($groups, $request->user());

        foreach (['featured', 'todayLaunches', 'recent', 'topRated'] as $k) {
            $feed[$k] = $marked[$k];
        }
        foreach (array_keys($feed['trending']) as $window) {
            $feed['trending'][$window] = $marked['trending.'.$window];
        }

        return $feed;
    }
}
