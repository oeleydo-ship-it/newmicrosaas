<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\Services\HomeFeed;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Home', [
            'feed' => HomeFeed::build(),
            'popularSearches' => ['AI writing', 'Project management', 'Design tools', 'Analytics', 'Developer tools'],
        ]);
    }
}
