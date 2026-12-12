<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Services\HomeFeed;
use App\Domain\Search\Services\SearchLogger;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Home', [
            'feed' => HomeFeed::build(),
            // Real top queries once there are enough of them (SearchLogger), else the static defaults.
            'popularSearches' => SearchLogger::popularOrDefault(),
        ]);
    }
}
