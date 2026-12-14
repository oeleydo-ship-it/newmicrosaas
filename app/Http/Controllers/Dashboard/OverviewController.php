<?php

namespace App\Http\Controllers\Dashboard;

use App\Domain\Community\Models\Review;
use App\Domain\Identity\Actions\ProvisionNewUser;
use App\Http\Controllers\Controller;
use App\Domain\Submission\Models\Submission;
use App\Domain\Catalog\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(Request $request, ProvisionNewUser $provision): Response
    {
        $user = $request->user();
        $profile = $provision->profileFor($user);

        return Inertia::render('Dashboard/Overview', [
            'stats' => [
                'reviews' => Review::query()->where('user_id', $user->id)->count(),
                'bookmarks' => DB::table('bookmarks')->where('user_id', $user->id)->count(),
                'votes' => DB::table('product_votes')->where('user_id', $user->id)->count(),
                'submissions' => Submission::query()->where('user_id', $user->id)->count(),
                'owned_products' => Product::query()->where('owner_id', $user->id)->count(),
                'unread_notifications' => $user->unreadNotifications()->count(),
            ],
            'recent_notifications' => NotificationsController::present($user->notifications()->latest()->limit(5)->get()),
            'profile_url' => '/u/'.$profile->username,
        ]);
    }
}
